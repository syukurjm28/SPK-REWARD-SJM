<?php
// =====================================================================
// INOVASI: Integrasi Generative AI untuk menerjemahkan angka hasil
// perangkingan (TOPSIS & SAW) menjadi narasi analisis berbahasa Indonesia
// yang mudah dibaca Pimpinan, lengkap dengan rekomendasi tindak lanjut.
//
// Desain penting: fitur ini TIDAK PERNAH membuat halaman gagal tampil.
// - Jika AI_API_KEY kosong -> langsung pakai narasi template (tanpa panggil API).
// - Jika panggilan API gagal/timeout/format tak terduga -> fallback diam-diam
//   ke narasi template, dan error aslinya disimpan ke $GLOBALS['ai_last_error']
//   hanya untuk ditampilkan ke Admin (bukan error teknis yang membingungkan
//   Pimpinan).
// =====================================================================

// ---------------------------------------------------------------------
// KONFIGURASI AI - nilai bawaan yang aman. Urutan prioritas (yang pertama menang):
//   1. define() di config.php (jika ada)
//   2. config.local.php (tidak ikut ke GitHub; lihat .gitignore)   <- dimuat di sini
//   3. environment variable (ANTHROPIC_API_KEY / OPENAI_API_KEY, AI_PROVIDER, AI_MODEL, AI_ENDPOINT)
//   4. bawaan di bawah (tanpa API key -> narasi template, aplikasi tetap berfungsi penuh)
// Mengapa di sini: config.php di repo hanya memuat komentar konfigurasi AI tanpa define(),
// sehingga fitur AI dan "Buat Penjelasan Saya" fatal error (konstanta tidak terdefinisi).
// ---------------------------------------------------------------------
if(is_file(__DIR__ . '/config.local.php')){ include_once __DIR__ . '/config.local.php'; }
$ai_prov = defined('AI_PROVIDER') ? AI_PROVIDER : (getenv('AI_PROVIDER') ?: 'anthropic');
defined('AI_PROVIDER') || define('AI_PROVIDER', $ai_prov);
defined('AI_API_KEY') || define('AI_API_KEY', trim((string)(getenv($ai_prov === 'openai' ? 'OPENAI_API_KEY' : 'ANTHROPIC_API_KEY') ?: getenv('AI_API_KEY') ?: '')));
defined('AI_MODEL') || define('AI_MODEL', getenv('AI_MODEL') ?: ($ai_prov === 'openai' ? 'gpt-4o-mini' : 'claude-sonnet-5-5'));
defined('AI_ENDPOINT') || define('AI_ENDPOINT', (string)(getenv('AI_ENDPOINT') ?: ''));
defined('AI_BATAS_PERSONAL_HARIAN') || define('AI_BATAS_PERSONAL_HARIAN', 5); // 0 = tanpa batas
unset($ai_prov);

function ai_ringkasanData($t, $s = null){
	$ringkas = array();
	foreach($t['data'] as $d){
		$ringkas[$d['id']] = array(
			'nama' => $d['nama'],
			'rank_topsis' => $d['rank'], 'v_topsis' => round($d['v'], 4), 'ket_topsis' => $d['ket']
		);
	}
	if($s !== null){
		foreach($s['data'] as $d){
			if(isset($ringkas[$d['id']])){
				$ringkas[$d['id']]['rank_saw'] = $d['rank'];
				$ringkas[$d['id']]['v_saw'] = round($d['v'], 4);
				$ringkas[$d['id']]['ket_saw'] = $d['ket'];
			}
		}
	}
	usort($ringkas, function($a, $b){ return $a['rank_topsis'] <=> $b['rank_topsis']; });
	return array_values($ringkas);
}

function ai_buatPrompt($ringkas, $belum){
	$baris = array();
	foreach($ringkas as $r){
		$extra = isset($r['rank_saw']) ? sprintf(" | SAW: peringkat %d, utility %.4f (%s)", $r['rank_saw'], $r['v_saw'], $r['ket_saw']) : "";
		$baris[] = sprintf("- %s: TOPSIS peringkat %d, nilai V %.4f, kategori \"%s\"%s",
			$r['nama'], $r['rank_topsis'], $r['v_topsis'], $r['ket_topsis'], $extra);
	}
	$teksBelum = count($belum) > 0
		? "Karyawan berikut belum dinilai lengkap sehingga tidak diikutkan: ".implode(', ', array_map(function($b){ return $b['nama_alternatif']; }, $belum)).".\n"
		: "";

	return "Kamu adalah asisten analis HR pada Pabrik Plastik \"Sukses Mandiri\". ".
		"Berikut hasil perangkingan karyawan calon penerima reward bonus memakai metode TOPSIS".
		(count($ringkas) > 0 && isset($ringkas[0]['rank_saw']) ? " dan SAW sebagai pembanding" : "").":\n\n".
		implode("\n", $baris)."\n\n".$teksBelum.
		"Tuliskan ringkasan analisis dalam Bahasa Indonesia (3-5 kalimat, bahasa formal namun ringkas) untuk Pimpinan, berisi: ".
		"(1) siapa yang paling layak dan mengapa secara umum, (2) catatan bila ada perbedaan hasil antar metode, ".
		"(3) satu saran tindak lanjut praktis. Jangan gunakan format markdown atau heading, cukup paragraf biasa.";
}

// Narasi cadangan berbasis aturan - tidak butuh internet/API sama sekali.
function ai_narasiTemplate($ringkas, $belum){
	if(count($ringkas) == 0){ return "Belum ada data penilaian yang bisa dianalisis."; }
	$top = $ringkas[0];
	$jmlSangatLayak = count(array_filter($ringkas, function($r){ return $r['ket_topsis'] === 'Sangat Layak'; }));
	$jmlTidakLayak  = count(array_filter($ringkas, function($r){ return $r['ket_topsis'] === 'Tidak Layak'; }));

	$beda = 0;
	foreach($ringkas as $r){ if(isset($r['rank_saw']) && $r['rank_saw'] != $r['rank_topsis']){ $beda++; } }

	$kalimat = array();
	$kalimat[] = sprintf("Berdasarkan metode TOPSIS, %s berada di peringkat pertama dengan nilai preferensi %.4f (%s), sehingga menjadi kandidat paling layak menerima reward bonus periode ini.",
		$top['nama'], $top['v_topsis'], strtolower($top['ket_topsis']));
	$kalimat[] = sprintf("Secara keseluruhan terdapat %d karyawan pada kategori Sangat Layak dan %d karyawan pada kategori Tidak Layak dari %d karyawan yang dinilai lengkap.",
		$jmlSangatLayak, $jmlTidakLayak, count($ringkas));
	if(isset($top['rank_saw'])){
		if($beda == 0){
			$kalimat[] = "Hasil ini konsisten dengan metode pembanding SAW yang menghasilkan urutan peringkat yang sama, sehingga rekomendasi dapat digunakan dengan tingkat keyakinan tinggi.";
		} else {
			$kalimat[] = sprintf("Perlu dicatat, metode pembanding SAW menghasilkan urutan peringkat yang berbeda untuk %d karyawan, sehingga disarankan meninjau ulang bobot kriteria sebelum keputusan final diambil.", $beda);
		}
	}
	if(count($belum) > 0){
		$kalimat[] = sprintf("Selain itu, %d karyawan belum memiliki penilaian lengkap dan perlu segera dilengkapi agar tidak tertinggal pada proses perangkingan berikutnya.", count($belum));
	}
	$kalimat[] = "Disarankan agar Pimpinan memprioritaskan pencairan bonus untuk kategori Sangat Layak dan Layak terlebih dahulu, sambil memantau perkembangan karyawan pada kategori Dipertimbangkan.";
	return implode(' ', $kalimat);
}

// Rapikan akhir teks supaya tidak pernah menampilkan kalimat yang menggantung
// (terpotong di tengah) - dipakai sebagai jaring pengaman tambahan di luar batas
// max_tokens, karena panjang jawaban model tidak pernah bisa dijamin 100% pasti.
// Jika teks sudah berakhir dengan tanda baca kalimat, dikembalikan apa adanya
// (tidak ada perubahan); kalau tidak, dipotong ke akhir kalimat utuh terakhir.
function ai_rapikanAkhirKalimat($teks){
	$teks = trim((string)$teks);
	if($teks === ''){ return $teks; }
	if(preg_match('/[.!?]["\')]?\s*$/u', $teks)){ return $teks; }
	$posisi = false;
	foreach(array('.', '!', '?') as $tanda){
		$p = strrpos($teks, $tanda);
		if($p !== false && ($posisi === false || $p > $posisi)){ $posisi = $p; }
	}
	// Hanya potong kalau masih tersisa isi yang cukup berarti setelah dipotong,
	// supaya tidak berujung memotong jadi nyaris kosong pada kasus ekstrem.
	if($posisi !== false && $posisi > 20){
		return substr($teks, 0, $posisi + 1);
	}
	return $teks;
}

// max_tokens default dinaikkan dari 500 -> 900: pada narasi personal yang
// merinci tiap kriteria, 500 token terbukti terlalu kecil dan memotong kalimat
// di tengah jalan sebelum selesai. $maxTokens bisa dilewatkan per panggilan
// bila suatu saat perlu disesuaikan lagi.
function ai_panggilAnthropic($prompt, $maxTokens = 900){
	$endpoint = AI_ENDPOINT !== '' ? AI_ENDPOINT : 'https://api.anthropic.com/v1/messages';
	$payload = json_encode(array(
		'model' => AI_MODEL,
		'max_tokens' => $maxTokens,
		'messages' => array(array('role' => 'user', 'content' => $prompt))
	));
	$ch = curl_init($endpoint);
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $payload,
		CURLOPT_HTTPHEADER => array(
			'Content-Type: application/json',
			'x-api-key: '.AI_API_KEY,
			'anthropic-version: 2023-06-01'
		),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 25
	));
	$res = curl_exec($ch);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err = curl_error($ch);
	curl_close($ch);
	if($res === false){ throw new Exception("Koneksi ke Anthropic API gagal: ".$err); }
	if($code < 200 || $code >= 300){ throw new Exception("Anthropic API mengembalikan status $code: ".substr($res, 0, 300)); }
	$data = json_decode($res, true);
	if(!isset($data['content'][0]['text'])){ throw new Exception("Format respons Anthropic API tidak dikenali."); }
	return ai_rapikanAkhirKalimat($data['content'][0]['text']);
}

function ai_panggilOpenAI($prompt, $maxTokens = 900){
	$endpoint = AI_ENDPOINT !== '' ? AI_ENDPOINT : 'https://api.openai.com/v1/chat/completions';
	$payload = json_encode(array(
		'model' => AI_MODEL,
		'max_tokens' => $maxTokens,
		'messages' => array(array('role' => 'user', 'content' => $prompt))
	));
	$ch = curl_init($endpoint);
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $payload,
		CURLOPT_HTTPHEADER => array(
			'Content-Type: application/json',
			'Authorization: Bearer '.AI_API_KEY
		),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 25
	));
	$res = curl_exec($ch);
	$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err = curl_error($ch);
	curl_close($ch);
	if($res === false){ throw new Exception("Koneksi ke OpenAI API gagal: ".$err); }
	if($code < 200 || $code >= 300){ throw new Exception("OpenAI API mengembalikan status $code: ".substr($res, 0, 300)); }
	$data = json_decode($res, true);
	if(!isset($data['choices'][0]['message']['content'])){ throw new Exception("Format respons OpenAI API tidak dikenali."); }
	return ai_rapikanAkhirKalimat($data['choices'][0]['message']['content']);
}

// Fungsi utama: hasilkan narasi analisis + simpan ke tabel ai_insight.
// $t = hasil hitungTopsis(), $s = hasil hitungSAW() (boleh null).
function ai_buatInsight($db, $t, $s = null){
	$ringkas = ai_ringkasanData($t, $s);
	$sumber = 'template';
	$konten = '';
	$GLOBALS['ai_last_error'] = '';

	if(AI_API_KEY !== ''){
		try {
			$prompt = ai_buatPrompt($ringkas, $t['belum']);
			$konten = (AI_PROVIDER === 'openai') ? ai_panggilOpenAI($prompt) : ai_panggilAnthropic($prompt);
			$sumber = 'ai';
		} catch (Throwable $e) {
			// Throwable (bukan Exception): bila ekstensi curl PHP tidak aktif, curl_init() melempar
			// Error, bukan Exception - tanpa ini janji "tidak pernah membuat halaman gagal" dilanggar.
			$GLOBALS['ai_last_error'] = $e->getMessage();
			$konten = '';
		}
	}
	if($konten === ''){
		$konten = ai_narasiTemplate($ringkas, $t['belum']);
		$sumber = 'template';
	}

	$ins = $db->prepare("insert into ai_insight (metode, id_alternatif, konten, sumber, dibuat_pada) values ('topsis', null, ?, ?, now())");
	$ins->execute(array($konten, $sumber));

	return array('konten' => $konten, 'sumber' => $sumber, 'error' => $GLOBALS['ai_last_error']);
}

function ai_insightTerakhir($db){
	return $db->query("select * from ai_insight where id_alternatif is null order by dibuat_pada desc limit 1")->fetch(PDO::FETCH_ASSOC);
}

function ai_riwayatInsight($db, $limit = 10){
	$limit = (int)$limit;
	return $db->query("select * from ai_insight where id_alternatif is null order by dibuat_pada desc limit $limit")->fetchAll(PDO::FETCH_ASSOC);
}

// =====================================================================
// INOVASI: Transparansi personal + AI coaching ("Mengapa saya belum layak?").
// Beda dengan ai_buatInsight() di atas (ringkasan UMUM untuk Pimpinan), fungsi-
// fungsi berikut membuat narasi PERSONAL untuk SATU karyawan saja - dipakai
// oleh profil-saya.php, hanya boleh diakses akun berhak-akses 'Karyawan' yang
// terhubung ke id_alternatif itu sendiri (dijaga di header.php).
//
// Sengaja murni membaca data yang SUDAH tersimpan (topsis_hasil, topsis_penilaian)
// tanpa memanggil hitungTopsis() - supaya karyawan membuka halamannya sendiri
// TIDAK memicu penghitungan ulang/penulisan ke hasil resmi seluruh perusahaan.
// =====================================================================

// Baca hasil & skor mentah SATU karyawan, lalu urutkan kriteria dari yang paling
// "menguntungkan untuk ditingkatkan" (bobot besar & skornya masih jauh dari 5).
function ai_analisisPersonal($db, $idAlternatif){
	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$totalBobot = 0;
	foreach($kriteria as $k){ $totalBobot += (float)$k['bobot_kriteria']; }
	if($totalBobot <= 0){ $totalBobot = 1; }

	$nilai = array();
	$stmt = $db->prepare("select id_kriteria, nilai_penilaian from topsis_penilaian where id_alternatif=?");
	$stmt->execute(array($idAlternatif));
	foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $r){ $nilai[$r['id_kriteria']] = (float)$r['nilai_penilaian']; }

	$lengkap = count($kriteria) > 0;
	foreach($kriteria as $k){ if(!isset($nilai[$k['id_kriteria']])){ $lengkap = false; } }
	if(!$lengkap){
		return array('lengkap' => false, 'diproses' => false, 'hasil' => null, 'total_dinilai' => 0, 'prioritas' => array());
	}

	$hasilStmt = $db->prepare("select * from topsis_hasil where id_alternatif=?");
	$hasilStmt->execute(array($idAlternatif));
	$hasil = $hasilStmt->fetch(PDO::FETCH_ASSOC);
	$totalDinilai = (int)$db->query("select count(*) from topsis_hasil where peringkat > 0")->fetchColumn();

	$subStmt = $db->prepare("select nama_sub_kriteria, indikator from topsis_sub_kriteria where id_kriteria=? and nilai_sub_kriteria=?");
	$prioritas = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$nilaiMentah = $nilai[$idk];
		$bobotNorm = (float)$k['bobot_kriteria'] / $totalBobot;
		$nextLabel = null; $nextIndikator = null;
		if($nilaiMentah < 5){
			$subStmt->execute(array($idk, $nilaiMentah + 1));
			$next = $subStmt->fetch(PDO::FETCH_ASSOC);
			if($next){ $nextLabel = $next['nama_sub_kriteria']; $nextIndikator = $next['indikator']; }
		}
		$prioritas[] = array(
			'id_kriteria' => $idk,
			'nama_kriteria' => $k['nama_kriteria'],
			'bobot' => $bobotNorm,
			'nilai_mentah' => $nilaiMentah,
			'gap' => (5 - $nilaiMentah) * $bobotNorm,
			'next_label' => $nextLabel,
			'next_indikator' => $nextIndikator
		);
	}
	usort($prioritas, function($a, $b){
		if($a['gap'] == $b['gap']){ return 0; }
		return ($a['gap'] < $b['gap']) ? 1 : -1;
	});

	// 'diproses' = Admin sudah menjalankan Eksekusi Perangkingan untuk karyawan ini (peringkat > 0).
	// Skor bisa sudah lengkap tetapi belum ada peringkat resmi; tanpa penanda ini halaman akan
	// menampilkan "peringkat #0" dan "Top 1%" yang keliru.
	$diproses = ($hasil && (int)$hasil['peringkat'] > 0);
	return array('lengkap' => true, 'diproses' => $diproses,
		'hasil' => ($hasil ?: array('peringkat'=>0,'nilai_preferensi'=>0,'keterangan'=>'Belum Dinilai')),
		'total_dinilai' => $totalDinilai, 'prioritas' => $prioritas);
}

// Sisa jatah pembuatan penjelasan personal untuk SATU karyawan dalam 24 jam terakhir
// (batas = AI_BATAS_PERSONAL_HARIAN di config.php; 0 = tanpa batas). Melindungi kuota API dari
// klik berulang akun Karyawan, sekaligus mencegah tabel ai_insight membengkak.
function ai_sisaJatahPersonal($db, $idAlternatif){
	$batas = (int)AI_BATAS_PERSONAL_HARIAN;
	if($batas <= 0){ return PHP_INT_MAX; }
	$s = $db->prepare("select count(*) from ai_insight where id_alternatif=? and metode='topsis-personal' and dibuat_pada >= (now() - interval 1 day)");
	$s->execute(array($idAlternatif));
	return max(0, $batas - (int)$s->fetchColumn());
}

function ai_buatPromptPersonal($nama, $analisis){
	$h = $analisis['hasil'];
	$baris = array();
	foreach($analisis['prioritas'] as $p){
		$ket = $p['next_indikator']
			? sprintf(" - untuk naik ke level \"%s\": %s", $p['next_label'], $p['next_indikator'])
			: " (sudah pada skor maksimal)";
		$baris[] = sprintf("- %s: skor saat ini %d/5 (bobot kriteria %.0f%%)%s", $p['nama_kriteria'], $p['nilai_mentah'], $p['bobot'] * 100, $ket);
	}
	return "Kamu adalah AI coach HR yang suportif dan membangun untuk karyawan Pabrik Plastik \"Sukses Mandiri\". ".
		"Karyawan bernama $nama. Hasil penilaian TOPSIS periode ini: peringkat #{$h['peringkat']} dari {$analisis['total_dinilai']} karyawan, ".
		"nilai preferensi ".round((float)$h['nilai_preferensi'], 4).", kategori \"{$h['keterangan']}\".\n\n".
		"Rincian skor per kriteria (sudah diurutkan dari yang paling berpengaruh untuk ditingkatkan):\n".implode("\n", $baris)."\n\n".
		"Tuliskan penjelasan personal untuk karyawan ini langsung ke yang bersangkutan (4-6 kalimat, Bahasa Indonesia, nada hangat ".
		"dan memotivasi, BUKAN menghakimi, JANGAN menyebut nama karyawan lain): (1) ringkas posisi mereka saat ini secara jujur ".
		"namun suportif, (2) sebutkan 1-2 kriteria paling prioritas untuk ditingkatkan dan alasannya, (3) langkah konkret memakai ".
		"indikator yang diberikan untuk naik ke level berikutnya, (4) kalimat penutup yang memotivasi. Jangan pakai format markdown.";
}

// Narasi cadangan berbasis aturan untuk versi personal - tidak butuh internet/API.
function ai_narasiPersonalTemplate($nama, $analisis){
	if(!$analisis['lengkap']){
		return "Halo $nama, penilaian Anda untuk periode ini belum lengkap. Silakan hubungi Admin/HR untuk melengkapi data penilaian terlebih dahulu.";
	}
	if(empty($analisis['diproses'])){
		return "Halo $nama, skor penilaian Anda sudah lengkap, tetapi peringkat resmi periode ini belum diproses. Silakan hubungi Admin/HR agar menjalankan perangkingan terlebih dahulu; setelah itu penjelasan personal Anda dapat dibuat.";
	}
	$h = $analisis['hasil'];
	$top = $analisis['prioritas'][0];
	$kalimat = array();
	$kalimat[] = sprintf("Halo %s, saat ini Anda berada di peringkat #%d dari %d karyawan dengan nilai preferensi %.4f, masuk kategori \"%s\".",
		$nama, $h['peringkat'], $analisis['total_dinilai'], (float)$h['nilai_preferensi'], strtolower($h['keterangan']));
	if($top['gap'] > 0){
		$kalimat[] = sprintf("Kriteria yang paling berpengaruh untuk Anda tingkatkan saat ini adalah %s, karena bobotnya cukup besar (%.0f%%) dan skor Anda di situ masih %d dari 5.",
			$top['nama_kriteria'], $top['bobot'] * 100, $top['nilai_mentah']);
		if($top['next_indikator']){
			$kalimat[] = sprintf("Untuk naik ke level \"%s\" pada kriteria tersebut, acuannya adalah: %s", $top['next_label'], $top['next_indikator']);
		}
	} else {
		$kalimat[] = "Skor Anda pada seluruh kriteria sudah maksimal - pertahankan performa yang sangat baik ini.";
	}
	$kalimat[] = "Teruslah berusaha dan konsisten - setiap perbaikan kecil akan berdampak positif pada penilaian Anda ke depannya.";
	return implode(' ', $kalimat);
}

// Fungsi utama personal: hasilkan narasi + simpan ke ai_insight dengan id_alternatif terisi.
function ai_buatInsightPersonal($db, $idAlternatif){
	$namaStmt = $db->prepare("select nama_alternatif from topsis_alternatif where id_alternatif=?");
	$namaStmt->execute(array($idAlternatif));
	$nama = $namaStmt->fetchColumn();
	if($nama === false){ $nama = 'Karyawan'; }

	$analisis = ai_analisisPersonal($db, $idAlternatif);
	$sumber = 'template'; $konten = '';

	if($analisis['lengkap'] && !empty($analisis['diproses']) && AI_API_KEY !== ''){
		try {
			$prompt = ai_buatPromptPersonal($nama, $analisis);
			$konten = (AI_PROVIDER === 'openai') ? ai_panggilOpenAI($prompt) : ai_panggilAnthropic($prompt);
			$sumber = 'ai';
		} catch (Throwable $e) {
			$konten = '';
		}
	}
	if($konten === ''){
		$konten = ai_narasiPersonalTemplate($nama, $analisis);
		$sumber = 'template';
	}

	$ins = $db->prepare("insert into ai_insight (metode, id_alternatif, konten, sumber, dibuat_pada) values ('topsis-personal', ?, ?, ?, now())");
	$ins->execute(array($idAlternatif, $konten, $sumber));

	return array('konten' => $konten, 'sumber' => $sumber, 'analisis' => $analisis);
}

function ai_insightPersonalTerakhir($db, $idAlternatif){
	$s = $db->prepare("select * from ai_insight where id_alternatif=? and metode='topsis-personal' order by dibuat_pada desc limit 1");
	$s->execute(array($idAlternatif));
	return $s->fetch(PDO::FETCH_ASSOC);
}
?>
