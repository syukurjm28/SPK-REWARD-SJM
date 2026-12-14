<?php
// Uji perbaikan: (1) bobot Entropy tidak drift & bisa dipulihkan, (2) tumpukan Entropy+Fair,
// (3) hash kata sandi & migrasi dari MD5, (4) skema.  Jalankan:  php tools/test-perbaikan.php
// MENGUBAH data bobot sementara lalu MEMULIHKAN seperti semula di akhir (aman untuk DB demo).
chdir(__DIR__ . '/..');
include "config.php";
include_once "auth_lib.php";
include_once "topsis.php";
include_once "fair_topsis.php";   // memuat entropy.php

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

// pembersihan
$db->exec("delete from topsis_bobot_adil");
$db->exec("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null");
$u = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
foreach($asli as $id => $w){ $u->execute(array($w, $id)); }
cek("data bobot dipulihkan seperti semula setelah uji", sama(bobotResmi($db), $asli, 0));

echo "\nRingkasan: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
