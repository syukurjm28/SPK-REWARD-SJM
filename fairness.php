<?php
// =====================================================================
// INOVASI: Audit Keadilan (Fairness Check) hasil keputusan TOPSIS.
//
// Latar belakang masalah: sebuah SPK bisa saja "matematis benar" tapi hasil
// keputusannya ternyata berkorelasi dengan atribut yang BUKAN bagian dari
// kriteria resmi (jenis kelamin, shift kerja, masa kerja) - baik secara
// langsung pada keputusan akhir, maupun secara tidak langsung lewat kriteria
// yang jadi "proxy" atribut tersebut. Modul ini TIDAK membuktikan ada/tidaknya
// diskriminasi secara hukum - ia hanya alat bantu audit awal yang mendorong
// peninjauan lebih lanjut oleh HR bila ada sinyal mencurigakan.
//
// Dua metrik yang dipakai, keduanya metrik keadilan (fairness) yang sudah
// mapan dan dipakai di dunia nyata, bukan metrik buatan sendiri:
// 1. Disparate Impact Ratio / "aturan empat-perlima" (four-fifths rule) -
//    standar yang dipakai regulator ketenagakerjaan AS (EEOC) untuk menguji
//    potensi dampak tidak setara suatu keputusan seleksi/promosi terhadap
//    kelompok berbeda. Rasio tingkat "lolos" (Sangat Layak/Layak) kelompok
//    terendah dibanding kelompok tertinggi; rasio < 0,8 dianggap berpotensi bias.
// 2. Korelasi Pearson antara atribut non-kriteria dengan nilai preferensi V
//    hasil TOPSIS, dan dengan nilai mentah tiap kriteria (uji proxy bias).
// =====================================================================

// Korelasi Pearson sederhana antara dua deret angka; null bila data kurang dari 3
// atau salah satu deret konstan (tidak punya variasi untuk dikorelasikan).
function pearsonCorr($xs, $ys){
	$n = count($xs);
	if($n < 3 || $n != count($ys)){ return null; }
	$mx = array_sum($xs) / $n;
	$my = array_sum($ys) / $n;
	$sxy = 0; $sxx = 0; $syy = 0;
	foreach($xs as $i => $x){
		$dx = $x - $mx; $dy = $ys[$i] - $my;
		$sxy += $dx * $dy; $sxx += $dx * $dx; $syy += $dy * $dy;
	}
	if($sxx <= 0 || $syy <= 0){ return null; }
	return $sxy / sqrt($sxx * $syy);
}

function labelKorelasi($r){
	if($r === null){ return 'Data belum cukup'; }
	$a = abs($r);
	if($a < 0.3){ return 'Lemah / tidak signifikan'; }
	if($a < 0.6){ return 'Sedang - perlu diperhatikan'; }
	return 'Kuat - perlu ditinjau lebih lanjut';
}

// Disparate impact ratio ("aturan empat-perlima") untuk satu atribut kategorikal
// ($kolom: 'jenis_kelamin' atau 'shift'). Dihitung dari hasil TOPSIS TERAKHIR
// yang tersimpan di topsis_hasil (jalankan Eksekusi Perangkingan dulu).
function hitungDisparateImpact($db, $kolom){
	$kolomAman = in_array($kolom, array('jenis_kelamin', 'shift')) ? $kolom : 'jenis_kelamin';
	$rows = $db->query("
		select s.$kolomAman as grp, h.keterangan
		from topsis_atribut_sensitif s
		join topsis_hasil h on h.id_alternatif = s.id_alternatif
		where s.$kolomAman is not null and h.peringkat > 0
	")->fetchAll(PDO::FETCH_ASSOC);

	$grup = array();
	foreach($rows as $r){
		$g = $r['grp'];
		if(!isset($grup[$g])){ $grup[$g] = array('total'=>0, 'positif'=>0); }
		$grup[$g]['total']++;
		if(in_array($r['keterangan'], array('Sangat Layak','Layak'))){ $grup[$g]['positif']++; }
	}
	if(count($grup) < 2){
		return array('cukup_data' => false, 'grup' => $grup);
	}

	$rate = array();
	foreach($grup as $g => $d){ $rate[$g] = $d['total'] > 0 ? $d['positif'] / $d['total'] : 0; }
	$maxRate = max($rate);

	$hasil = array();
	foreach($grup as $g => $d){
		$ratio = $maxRate > 0 ? $rate[$g] / $maxRate : null;
		$hasil[$g] = array(
			'total' => $d['total'],
			'positif' => $d['positif'],
			'rate' => $rate[$g],
			'ratio_terhadap_tertinggi' => $ratio,
			'berpotensi_bias' => ($ratio !== null && $ratio < 0.8 && $rate[$g] < $maxRate)
		);
	}
	return array('cukup_data' => true, 'hasil' => $hasil);
}

// Korelasi masa kerja dengan hasil akhir TOPSIS, dan dengan nilai mentah tiap
// kriteria (uji proxy: kriteria mana yang diam-diam "mewakili" masa kerja).
function hitungKorelasiMasaKerja($db){
	$rows = $db->query("
		select s.masa_kerja_tahun, h.nilai_preferensi
		from topsis_atribut_sensitif s
		join topsis_hasil h on h.id_alternatif = s.id_alternatif
		where s.masa_kerja_tahun is not null and h.peringkat > 0
	")->fetchAll(PDO::FETCH_ASSOC);
	$xs = array_map('floatval', array_column($rows, 'masa_kerja_tahun'));
	$ys = array_map('floatval', array_column($rows, 'nilai_preferensi'));
	$korelasiHasil = pearsonCorr($xs, $ys);

	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$perKriteria = array();
	$stmt = $db->prepare("
		select s.masa_kerja_tahun, p.nilai_penilaian
		from topsis_atribut_sensitif s
		join topsis_penilaian p on p.id_alternatif = s.id_alternatif and p.id_kriteria = ?
		where s.masa_kerja_tahun is not null
	");
	foreach($kriteria as $k){
		$stmt->execute(array($k['id_kriteria']));
		$pr = $stmt->fetchAll(PDO::FETCH_ASSOC);
		$kx = array_map('floatval', array_column($pr, 'masa_kerja_tahun'));
		$ky = array_map('floatval', array_column($pr, 'nilai_penilaian'));
		$perKriteria[] = array(
			'nama_kriteria' => $k['nama_kriteria'],
			'n' => count($kx),
			'korelasi' => pearsonCorr($kx, $ky)
		);
	}

	return array('n' => count($rows), 'korelasi_dengan_hasil' => $korelasiHasil, 'per_kriteria' => $perKriteria);
}

function jumlahAtributTerisi($db){
	return (int)$db->query("select count(*) from topsis_atribut_sensitif
		where jenis_kelamin is not null or masa_kerja_tahun is not null or shift is not null")->fetchColumn();
}
?>
