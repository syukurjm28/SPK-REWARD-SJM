<?php
// Uji perbaikan: (1) bobot Entropy tidak drift & bisa dipulihkan, (2) tumpukan Entropy+Fair,
// (3) hash kata sandi & migrasi dari MD5, (4) skema.  Jalankan:  php tools/test-perbaikan.php
// Tes ini MENGUBAH data bobot sementara. Keadaan awal (tabel topsis_kriteria.bobot_kriteria, topsis_bobot_entropi,
// topsis_bobot_adil) dicadangkan per baris dan DIPULIHKAN PERSIS di akhir - juga bila tes berhenti di tengah
// (shutdown function) - sehingga aman dijalankan pada database yang sedang dipakai. Tetap disarankan menjalankannya pada salinan.
chdir(__DIR__ . '/..');
include "config.php";
include_once "auth_lib.php";
include_once "topsis.php";
include_once "fair_topsis.php";   // memuat entropy.php

// ---- Cadangan keadaan awal & pemulihan persis ----
$cadangan = array(); $kolomBobotKrit = array();
foreach(array('topsis_bobot_entropi', 'topsis_bobot_adil') as $tb){
	try { $cadangan[$tb] = $db->query("select * from $tb")->fetchAll(PDO::FETCH_ASSOC); } catch(Exception $e){ $cadangan[$tb] = null; }
}
foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ $kolomBobotKrit[$r['id_kriteria']] = $r['bobot_kriteria']; }
function pulihkanCadangan(){
	global $db, $cadangan, $kolomBobotKrit;
	if(!isset($db)){ return; }
	if($db->inTransaction()){ $db->rollBack(); }
	foreach($cadangan as $tb => $rows){
		if($rows === null){ continue; }
		$db->exec("delete from $tb");
		foreach($rows as $r){
			$kol = array_keys($r);
			$st = $db->prepare("insert into $tb (" . implode(',', $kol) . ") values (" . implode(',', array_fill(0, count($kol), '?')) . ")");
			$st->execute(array_values($r));
		}
	}
	$u = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
	foreach($kolomBobotKrit as $id => $w){ $u->execute(array($w, $id)); }
}
register_shutdown_function('pulihkanCadangan');

$lulus = 0; $gagal = 0;
function cek($nama, $ok, $info = ''){
	global $lulus, $gagal;
	if($ok){ $lulus++; echo "  [OK]   $nama\n"; } else { $gagal++; echo "  [GAGAL] $nama  $info\n"; }
}
function bobotResmi($db){
	$o = array();
	foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ $o[$r['id_kriteria']] = (float)$r['bobot_kriteria']; }
	return $o;
}
function sama($a, $b, $tol = 1e-12){
	if(array_keys($a) != array_keys($b)){ return false; }
	foreach($a as $k => $v){ if(abs($v - $b[$k]) > $tol){ return false; } }
	return true;
}

echo "1. Hash kata sandi\n";
$h = spk_hash_password('rahasia-123');
cek("password_hash menghasilkan bcrypt (\$2y\$)", strpos($h, '$2y$') === 0 && strlen($h) == 60);
cek("hash bergaram: dua hash dari sandi sama berbeda", $h !== spk_hash_password('rahasia-123'));
cek("verifikasi sandi benar", spk_verify_password('rahasia-123', $h));
cek("verifikasi sandi salah ditolak", !spk_verify_password('rahasia-124', $h));
$md5 = md5('admin123');
cek("hash lama MD5 dikenali", spk_hash_legacy($md5) && !spk_hash_legacy($h));
cek("MD5 lama masih bisa diverifikasi (kompatibilitas)", spk_verify_password('admin123', $md5) && !spk_verify_password('x', $md5));
cek("MD5 huruf besar tetap diverifikasi", spk_verify_password('admin123', strtoupper($md5)));
cek("MD5 perlu rehash, bcrypt baru tidak", spk_perlu_rehash($md5) && !spk_perlu_rehash($h));
cek("sandi kosong tidak lolos terhadap hash apa pun", !spk_verify_password('', $h) && !spk_verify_password('', $md5));
cek("hash tiruan penyama waktu valid", password_get_info(SPK_HASH_TIRUAN)['algoName'] == 'bcrypt');

echo "2. Skema selaras dengan kode\n";
foreach(array('id_alternatif' => 'topsis_admin', 'bobot_awal' => 'topsis_bobot_entropi', 'diterapkan' => 'topsis_bobot_entropi') as $col => $tbl){
	$st = $db->prepare("select count(*) from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?");
	$st->execute(array($tbl, $col));
	cek("kolom $tbl.$col ada", $st->fetchColumn() == 1);
}
$c = $db->query("select column_type, character_maximum_length l from information_schema.columns where table_schema = database() and table_name='topsis_admin' and column_name in ('hak_akses','password') order by column_name")->fetchAll(PDO::FETCH_ASSOC);
cek("hak_akses memuat Karyawan", strpos($c[0]['column_type'], 'Karyawan') !== false);
cek("password VARCHAR(255)", (int)$c[1]['l'] >= 255);

echo "3. Entropy: tidak drift, bisa dipulihkan\n";
$asli = bobotResmi($db);
$db->exec("delete from topsis_bobot_adil");
$db->exec("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null");

$r1 = hitungDanSimpanEntropi($db, 0.5);
$g1 = array(); $s1 = array();
foreach($r1['hasil'] as $x){ $g1[$x['id_kriteria']] = $x['gabungan']; $s1[$x['id_kriteria']] = $x['subjektif']; }
$tot = array_sum($asli); $asliNorm = array(); foreach($asli as $k => $v){ $asliNorm[$k] = $v / $tot; }
cek("bobot subjektif dasar = bobot resmi awal (ternormalisasi)", sama($s1, $asliNorm));

$n = terapkanBobotGabungan($db);
cek("terapkan: mengembalikan jumlah kriteria", $n == count($asli), "n=$n");
cek("bobot resmi = bobot gabungan", sama(bobotResmi($db), $g1));
cek("bobot awal tersimpan persis (mentah)", sama(entropiDiterapkan($db), $asli));

// Inilah skenario yang dulu menyebabkan drift: hitung ulang SETELAH diterapkan.
$r2 = hitungDanSimpanEntropi($db, 0.5);
$g2 = array(); $s2 = array();
foreach($r2['hasil'] as $x){ $g2[$x['id_kriteria']] = $x['gabungan']; $s2[$x['id_kriteria']] = $x['subjektif']; }
cek("hitung ulang setelah diterapkan: bobot subjektif tetap yang asli", sama($s2, $asliNorm));
cek("hitung ulang setelah diterapkan: bobot gabungan identik (tanpa drift)", sama($g2, $g1));
terapkanBobotGabungan($db);
cek("terapkan ulang tidak menimpa bobot awal", sama(entropiDiterapkan($db), $asli));
cek("terapkan ulang: bobot resmi tetap = gabungan", sama(bobotResmi($db), $g1));
for($i = 0; $i < 5; $i++){ hitungDanSimpanEntropi($db, 0.5); terapkanBobotGabungan($db); }
cek("5x (hitung+terapkan) tidak menggeser bobot", sama(bobotResmi($db), $g1));

// alpha berbeda memakai dasar yang sama
$r3 = hitungDanSimpanEntropi($db, 1.0);
$ok = true; foreach($r3['hasil'] as $x){ if(abs($x['gabungan'] - $asliNorm[$x['id_kriteria']]) > 1e-12){ $ok = false; } }
cek("alpha=1 setelah diterapkan = bobot subjektif asli (bukan gabungan lama)", $ok);
hitungDanSimpanEntropi($db, 0.5);

$p = pulihkanBobotAwalEntropi($db);
cek("pulihkan: jumlah kriteria", $p == count($asli));
cek("pulihkan: bobot resmi kembali PERSIS seperti semula", sama(bobotResmi($db), $asli, 0));
cek("pulihkan: bendera & bobot_awal dibersihkan", count(entropiDiterapkan($db)) == 0);
cek("pulihkan lagi saat tak ada yang diterapkan -> 0", pulihkanBobotAwalEntropi($db) == 0);

echo "4. Tumpukan Entropy -> Fair-TOPSIS\n";
hitungDanSimpanEntropi($db, 0.5); terapkanBobotGabungan($db);
$komb = bobotResmi($db);
// Fair dihitung dari bobot gabungan (bobot resmi saat ini), disimpan lalu diterapkan
$ids = array_keys($komb);
$adil = array(); $j = 0; foreach($ids as $id){ $adil[$id] = ($j == 0) ? $komb[$id] * 0.6 : $komb[$id]; $j++; }
$tot = array_sum($adil); foreach($adil as $k => $v){ $adil[$k] = $v / $tot; }
cek("Fair disimpan di atas Entropy", ftSimpanBobotAdil($db, $komb, $adil, 'proxy', 'uji'));
cek("Fair diterapkan di atas Entropy", ftTerapkanBobotAdil($db) == count($ids) && sama(bobotResmi($db), $adil));
cek("Entropy TIDAK bisa diterapkan saat Fair aktif", terapkanBobotGabungan($db) == -1);
cek("Entropy TIDAK bisa dipulihkan saat Fair aktif", pulihkanBobotAwalEntropi($db) == -1);
$rr = hitungDanSimpanEntropi($db, 0.5); $ss = array(); foreach($rr['hasil'] as $x){ $ss[$x['id_kriteria']] = $x['subjektif']; }
cek("hitung Entropy saat Fair+Entropy aktif: dasar tetap bobot subjektif asli", sama($ss, $asliNorm));
cek("bobot resmi tak berubah oleh perhitungan Entropy", sama(bobotResmi($db), $adil));
ftPulihkanBobotAwal($db);
cek("lepas Fair: bobot resmi kembali ke bobot gabungan Entropy", sama(bobotResmi($db), $komb));
cek("lepas Entropy setelah Fair: kembali PERSIS ke bobot asli", pulihkanBobotAwalEntropi($db) == count($ids) && sama(bobotResmi($db), $asli, 0));

// Fair saja (tanpa Entropy): dasar Entropy tidak tercemar bobot Fair
ftSimpanBobotAdil($db, $asli, $adil, 'proxy', 'uji'); ftTerapkanBobotAdil($db);
$rr = hitungDanSimpanEntropi($db, 0.5); $ss = array(); foreach($rr['hasil'] as $x){ $ss[$x['id_kriteria']] = $x['subjektif']; }
cek("Fair saja aktif: dasar subjektif Entropy = bobot_awal Fair (tidak tercemar)", sama($ss, $asliNorm));
ftPulihkanBobotAwal($db);

echo "5. Keadaan warisan (bobot Entropy diterapkan di versi lama, lalu Fair di atasnya)\n";
$db->exec("delete from topsis_bobot_adil");
$db->exec("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null");
$u0 = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
foreach($asli as $id => $w){ $u0->execute(array($w, $id)); }
cek("keadaan bersih: tidak ada deteksi warisan", entropiDeteksiLegacy($db) === null);

// Meniru versi LAMA: hitung (alpha 0 = Entropy murni) lalu timpa bobot_kriteria TANPA mencatat bobot_awal
$rl = hitungDanSimpanEntropi($db, 0.0);
$gl = array(); foreach($rl['hasil'] as $x){ $gl[$x['id_kriteria']] = $x['gabungan']; }
$db->exec("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null");
foreach($gl as $id => $w){ $u0->execute(array($w, $id)); }
$leg = entropiDeteksiLegacy($db);
cek("terdeteksi: bobot resmi = bobot gabungan, tanpa catatan penerapan", $leg !== null && sama($leg, $asliNorm));
// lalu Fair diterapkan di atasnya (persis keadaan database yang dilaporkan pengguna)
$adilL = array(); $jj = 0; foreach($gl as $id => $w){ $adilL[$id] = ($jj == 0) ? $w * 0.5 : $w; $jj++; }
$tt = array_sum($adilL); foreach($adilL as $k => $v){ $adilL[$k] = $v / $tt; }
ftSimpanBobotAdil($db, $gl, $adilL, 'proxy', 'uji'); ftTerapkanBobotAdil($db);
cek("terdeteksi juga saat Fair sedang diterapkan di atasnya", entropiDeteksiLegacy($db) !== null);
$kritL = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
cek("bobotSubjektifDasar pada keadaan warisan = bobot subjektif asli (dipakai Analisis Hibrida)", sama(bobotSubjektifDasar($db, $kritL), $asliNorm));
cek("... dan hanya-baca: status penerapan tidak berubah", count(entropiDiterapkan($db)) == 0);
cek("bobot resmi (Fair) tidak disentuh oleh deteksi", sama(bobotResmi($db), $adilL));

$rn = hitungDanSimpanEntropi($db, 0.5);
$sn = array(); foreach($rn['hasil'] as $x){ $sn[$x['id_kriteria']] = $x['subjektif']; }
cek("hitung ulang pada keadaan warisan: bobot subjektif ASLI tidak tertimpa", sama($sn, $asliNorm));
cek("status dicatat otomatis (diterapkan, bobot_awal = bobot subjektif asli)", sama(entropiDiterapkan($db), $asliNorm));
cek("deteksi tidak berulang setelah dicatat", entropiDeteksiLegacy($db) === null);
cek("bobot resmi masih bobot Fair (tidak berubah)", sama(bobotResmi($db), $adilL));
cek("Entropy tidak bisa dipulihkan sebelum Fair dilepas", pulihkanBobotAwalEntropi($db) == -1);
ftPulihkanBobotAwal($db);
cek("lepas Fair: kembali ke bobot Entropy yang diterapkan dulu", sama(bobotResmi($db), $gl));
cek("lepas Entropy: kembali PERSIS ke bobot subjektif asli", pulihkanBobotAwalEntropi($db) == count($asli) && sama(bobotResmi($db), $asli, 1e-12));

// alpha = 1: bobot gabungan == subjektif, bukan keadaan warisan (tidak ada yang perlu dipulihkan)
hitungDanSimpanEntropi($db, 1.0);
cek("alpha=1 (gabungan = subjektif) tidak dianggap keadaan warisan", entropiDeteksiLegacy($db) === null);
cek("perbaiki saat tak ada keadaan warisan -> 0", entropiPerbaikiStatusLegacy($db) == 0);

echo "6. Semua nama tabel di kode PHP benar-benar ada di database\n";
// Menangkap bug seperti hibrida.php yang masih memakai skema lama (saw_kriteria dst.).
$ada = array();
foreach($db->query("select table_name n from information_schema.tables where table_schema = database()")->fetchAll(PDO::FETCH_ASSOC) as $r){ $ada[strtolower($r['n'])] = true; }
$dibuatKode = array('hibrida_hasil' => true, 'hibrida_uji_vikor' => true); // juga dibuat on-demand oleh hy_pastikan_tabel()
$salah = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.', FilesystemIterator::SKIP_DOTS));
foreach($it as $f){
	$path = str_replace('\\', '/', $f->getPathname());
	if(substr($path, -4) != '.php' || strpos($path, 'fpdf181') !== false || strpos($path, '/tools/') !== false){ continue; }
	$kode = file_get_contents($path);
	if(preg_match_all('/\b(?:from|join|into|update|table(?:\s+if\s+not\s+exists)?|columns\s+from)\s+`?((?:saw|topsis)_[a-z_]+|ai_insight)`?/i', $kode, $mm)){
		foreach(array_unique($mm[1]) as $t){
			$t = strtolower($t);
			if(!isset($ada[$t]) && !isset($dibuatKode[$t])){ $salah[] = "$path -> $t"; }
		}
	}
}
cek("tidak ada referensi ke tabel yang tidak ada", count($salah) == 0, implode('; ', $salah));

echo "7. Semua ikon yang dipakai halaman terdefinisi di header.php\n";
$hdr = file_get_contents('header.php');
preg_match('/\$ICO\s*=\s*array\((.*?)\n\);/s', $hdr, $bl);
preg_match_all("/'([a-z0-9_]+)'\s*=>/", $bl[1], $km);
$ikon = array_flip($km[1]); $hilang = array();
foreach(glob('*.php') as $f){
	$kode = file_get_contents($f);
	preg_match_all("/spk_head\('([a-z0-9_]+)'/", $kode, $a);
	preg_match_all("/\\\$ICO\['([a-z0-9_]+)'\]/", $kode, $b);
	foreach(array_merge($a[1], $b[1]) as $k){ if(!isset($ikon[$k])){ $hilang[$f.':'.$k] = true; } }
}
cek("tidak ada ikon yang tak terdefinisi", count($hilang) == 0, implode(', ', array_keys($hilang)));

echo "8. Tautan menu & laporan menuju tujuan yang ada\n";
$lap = file_get_contents('laporan.php');
preg_match("/\\\$judul\s*=\s*array\((.*?)\n\);/s", $lap, $jb);
preg_match_all("/'([a-z]+)'\s*=>/", $jb[1], $jk);
$kategoriLaporan = array_flip($jk[1]); $gantung = array();
$semuaFile = array();
foreach(glob('*.php') as $f){
	$kode = file_get_contents($f); $semuaFile[$f] = true;
	if(preg_match_all('/laporan\.php\?kategori=([a-z]+)/', $kode, $m)){ foreach($m[1] as $k){ if(!isset($kategoriLaporan[$k])){ $gantung[] = "$f -> kategori=$k"; } } }
}
cek("setiap laporan.php?kategori=X di kode didukung laporan.php", count($gantung) == 0, implode('; ', $gantung));
$mati = array();
foreach(array('header.php') as $f){
	if(preg_match_all("/spk_link\('([a-z0-9_\-]+\.php)'/", file_get_contents($f), $m)){ foreach($m[1] as $t){ if(!isset($semuaFile[$t])){ $mati[] = $t; } } }
}
cek("setiap spk_link() di menu menuju file yang ada", count($mati) == 0, implode(', ', $mati));
cek("Analisis Hibrida ada di menu", strpos(file_get_contents('header.php'), "spk_link('hibrida.php'") !== false);
cek("Konsensus Hibrida ada di dropdown Laporan", strpos(file_get_contents('header.php'), 'laporan.php?kategori=hibrida') !== false);

echo "10. Kontrak data profil-saya.php <-> ai_analisisPersonal()\n";
include_once "ai.php";
preg_match_all("/\\\$analisis\['([a-z_]+)'\]/", file_get_contents('profil-saya.php'), $pk);
$dipakai = array_unique($pk[1]);
$idLengkap = (int)$db->query("select a.id_alternatif from topsis_alternatif a where (select count(*) from topsis_penilaian p where p.id_alternatif=a.id_alternatif) = (select count(*) from topsis_kriteria) order by a.id_alternatif limit 1")->fetchColumn();
$hLengkap = ai_analisisPersonal($db, $idLengkap);
$hKosong = ai_analisisPersonal($db, 999999);
$kurang = array();
foreach($dipakai as $k){
	if(!array_key_exists($k, $hLengkap)){ $kurang[] = "$k (data lengkap)"; }
	if(!array_key_exists($k, $hKosong)){ $kurang[] = "$k (data tak lengkap)"; }
}
cek("setiap kunci \$analisis[...] di profil-saya.php disediakan ai_analisisPersonal()", count($kurang) == 0, implode(', ', $kurang));
cek("'diproses' benar bila peringkat resmi sudah ada", $hLengkap['diproses'] === true || (int)$db->query("select count(*) from topsis_hasil where peringkat > 0")->fetchColumn() == 0);
cek("'diproses' salah untuk data tak lengkap", $hKosong['diproses'] === false);

echo "11. Semua konstanta AI_* yang dipakai kode terdefinisi (tanpa config.local.php & tanpa environment)\n";
$konst = array();
foreach(glob('*.php') as $f){
	if($f == 'config.php'){ continue; }
	if(preg_match_all('/\b(AI_[A-Z0-9_]+)\b/', file_get_contents($f), $m)){ foreach($m[1] as $k){ $konst[$k] = $f; } }
}
// jalankan di proses terpisah agar tidak terpengaruh konstanta yang sudah terdefinisi di sini
$kode = '$_ENV=array(); foreach(array("ANTHROPIC_API_KEY","OPENAI_API_KEY","AI_PROVIDER","AI_MODEL","AI_ENDPOINT","AI_API_KEY") as $e){ putenv($e); } '
	. 'chdir(' . var_export(getcwd(), true) . '); include "config.php"; include "ai.php"; $o=array(); '
	. 'foreach(' . var_export(array_keys($konst), true) . ' as $k){ $o[$k] = defined($k) ? constant($k) : "<<HILANG>>"; } echo json_encode($o);';
$out = @json_decode(shell_exec('env -u ANTHROPIC_API_KEY -u OPENAI_API_KEY -u AI_PROVIDER -u AI_MODEL -u AI_ENDPOINT -u AI_API_KEY ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($kode) . ' 2>&1'), true);
$hilang = array();
if(!is_array($out)){ $hilang[] = 'proses gagal'; } else { foreach($out as $k => $v){ if($v === '<<HILANG>>'){ $hilang[] = $k; } } }
cek("tidak ada konstanta AI_* yang hilang (" . count($konst) . " dipakai kode)", count($hilang) == 0, implode(', ', $hilang));
cek("bawaan aman: tanpa API key -> narasi template (AI_API_KEY kosong)", is_array($out) && isset($out['AI_API_KEY']) && $out['AI_API_KEY'] === '');
cek("bawaan batas harian = 5", is_array($out) && isset($out['AI_BATAS_PERSONAL_HARIAN']) && (int)$out['AI_BATAS_PERSONAL_HARIAN'] === 5);

// pembersihan
$db->exec("delete from topsis_bobot_adil");
$db->exec("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null");
$u = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
foreach($asli as $id => $w){ $u->execute(array($w, $id)); }
cek("data bobot dipulihkan seperti semula setelah uji", sama(bobotResmi($db), $asli, 0));

echo "9. Keadaan database dipulihkan persis seperti sebelum tes\n";
pulihkanCadangan();
$sama9 = true; $detail = '';
foreach($cadangan as $tb => $rows){
	if($rows === null){ continue; }
	$now = $db->query("select * from $tb")->fetchAll(PDO::FETCH_ASSOC);
	if($now != $rows){ $sama9 = false; $detail .= " $tb"; }
}
foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ if($kolomBobotKrit[$r['id_kriteria']] != $r['bobot_kriteria']){ $sama9 = false; $detail .= " bobot_kriteria"; } }
cek("topsis_bobot_entropi, topsis_bobot_adil, bobot_kriteria identik dengan keadaan awal", $sama9, $detail);

echo "\nRingkasan: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
