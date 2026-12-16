<?php
// Perhitungan metode TOPSIS (dipakai execute-rangking.php, laporan.php, perbandingan.php, sensitivitas.php)

function keteranganTopsis($v){
	if($v >= 0.75) return "Sangat Layak";
	if($v >= 0.50) return "Layak";
	if($v >= 0.25) return "Dipertimbangkan";
	return "Tidak Layak";
}

function classKet($ket){
	$map = array('Sangat Layak'=>'b-top','Layak'=>'b-ok','Dipertimbangkan'=>'b-mid','Tidak Layak'=>'b-low');
	return isset($map[$ket]) ? $map[$ket] : 'b-none';
}
function badgeKet($ket){
	$txt = ($ket === '' || $ket === null) ? 'Belum dinilai' : $ket;
	return '<span class="badge '.classKet($ket).'">'.htmlspecialchars($txt).'</span>';
}

// Susun ulang peringkat sembarang menjadi 1..n khusus di dalam himpunan $ids. Rumus Spearman di
// bawah hanya valid bila kedua peringkat adalah permutasi 1..n pada himpunan yang SAMA; kalau
// tidak (mis. hasil TOPSIS lebih baru daripada SAW karena ada karyawan yang baru dilengkapi
// nilainya), selisih peringkat mentah bisa membuat rho keluar dari rentang -1..1.
function spk_rankUlang($rank, $ids){
	usort($ids, function($a, $b) use ($rank){
		if($rank[$a] == $rank[$b]){ return $a <=> $b; }
		return $rank[$a] <=> $rank[$b];
	});
	$out = array();
	foreach($ids as $i => $id){ $out[$id] = $i + 1; }
	return $out;
}

// Korelasi peringkat Spearman antara dua pemeringkatan (dipakai perbandingan.php & sensitivitas.php)
// $rankA, $rankB: array [id_alternatif => peringkat]. Hanya id yang ada di keduanya yang dihitung.
function spearmanRho($rankA, $rankB){
	$ids = array_values(array_intersect(array_keys($rankA), array_keys($rankB)));
	$n = count($ids);
	if($n < 2){ return null; }
	$ra = spk_rankUlang($rankA, $ids);
	$rb = spk_rankUlang($rankB, $ids);
	$sumD2 = 0;
	foreach($ids as $id){ $d = $ra[$id] - $rb[$id]; $sumD2 += $d * $d; }
	return 1 - ((6 * $sumD2) / ($n * ($n * $n - 1)));
}

// Fungsi MURNI (tidak menyentuh database sama sekali): menghitung TOPSIS dari matriks
// keputusan $X dan peta bobot $bobotMap yang diberikan. Dipakai baik oleh hitungTopsis()
// (bobot dari topsis_kriteria, hasil disimpan ke DB) maupun sensitivitas.php (bobot
// diubah-ubah untuk simulasi "bagaimana jika", TIDAK disimpan ke DB).
function hitungTopsisData($kriteria, $bobotMap, $X, $alt){
	$totalBobot = array_sum($bobotMap);
	if($totalBobot <= 0){ $totalBobot = 1; }

	// Langkah 1: pembagi normalisasi = akar jumlah kuadrat tiap kriteria
	$pembagi = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$sum = 0;
		foreach($alt as $a){ $sum += pow($X[$a['id_alternatif']][$idk], 2); }
		$pembagi[$idk] = ($sum > 0) ? sqrt($sum) : 1;
	}

	// Langkah 2 & 3: normalisasi (R) dan normalisasi terbobot (Y)
	$data = array();
	foreach($alt as $a){
		$ida = $a['id_alternatif'];
		$row = array('id'=>$ida, 'nama'=>$a['nama_alternatif'], 'x'=>array(), 'r'=>array(), 'y'=>array());
		foreach($kriteria as $k){
			$idk = $k['id_kriteria'];
			$x = $X[$ida][$idk];
			$r = $x / $pembagi[$idk];
			$y = $r * ((float)$bobotMap[$idk] / $totalBobot);
			$row['x'][$idk] = $x;
			$row['r'][$idk] = $r;
			$row['y'][$idk] = $y;
		}
		$data[] = $row;
	}

	// Langkah 4: solusi ideal positif (A+) dan negatif (A-), semua kriteria bersifat benefit
	$aplus = array(); $amin = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$kolom = array();
		foreach($data as $d){ $kolom[] = $d['y'][$idk]; }
		if(count($kolom) > 0){
			$aplus[$idk] = max($kolom);
			$amin[$idk]  = min($kolom);
		} else {
			$aplus[$idk] = 0; $amin[$idk] = 0;
		}
	}

	// Langkah 5 & 6: jarak ke solusi ideal (D+, D-) dan nilai preferensi V
	foreach($data as $i => $d){
		$sp = 0; $sm = 0;
		foreach($kriteria as $k){
			$idk = $k['id_kriteria'];
			$sp += pow($d['y'][$idk] - $aplus[$idk], 2);
			$sm += pow($d['y'][$idk] - $amin[$idk], 2);
		}
		$dp = sqrt($sp); $dm = sqrt($sm);
		$data[$i]['dplus'] = $dp;
		$data[$i]['dmin']  = $dm;
		$data[$i]['v']     = ($dp + $dm) > 0 ? $dm / ($dp + $dm) : 0;
		$data[$i]['ket']   = keteranganTopsis($data[$i]['v']);
	}

	usort($data, function($a, $b){
		if($a['v'] == $b['v']) return 0;
		return ($a['v'] < $b['v']) ? 1 : -1;
	});
	foreach($data as $i => $d){ $data[$i]['rank'] = $i + 1; }

	return array('data'=>$data, 'aplus'=>$aplus, 'amin'=>$amin, 'pembagi'=>$pembagi);
}

// Ambil matriks keputusan X[id_alternatif][id_kriteria] dari topsis_penilaian, dan pisahkan
// alternatif yang nilainya lengkap ($alt) dari yang belum lengkap ($belum). Dipakai bersama
// oleh hitungTopsis(), saw.php, dan sensitivitas.php supaya datanya selalu konsisten.
function ambilMatriksPenilaian($db, $kriteria, $altRows){
	$X = array();
	$nilaiRows = $db->query("select * from topsis_penilaian")->fetchAll(PDO::FETCH_ASSOC);
	foreach($nilaiRows as $n){
		$X[$n['id_alternatif']][$n['id_kriteria']] = (float)$n['nilai_penilaian'];
	}
	$alt = array(); $belum = array();
	foreach($altRows as $a){
		$lengkap = count($kriteria) > 0;
		foreach($kriteria as $k){
			if(!isset($X[$a['id_alternatif']][$k['id_kriteria']])){ $lengkap = false; break; }
		}
		if($lengkap){ $alt[] = $a; } else { $belum[] = $a; }
	}
	return array('X'=>$X, 'alt'=>$alt, 'belum'=>$belum);
}

// Wrapper DB: ambil data dari tabel, hitung TOPSIS dengan bobot topsis_kriteria saat ini,
// lalu simpan hasil akhirnya ke topsis_hasil.
function hitungTopsis($db){
	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$m = ambilMatriksPenilaian($db, $kriteria, $altRows);
	$belum = $m['belum'];

	$bobotMap = array();
	foreach($kriteria as $k){ $bobotMap[$k['id_kriteria']] = (float)$k['bobot_kriteria']; }

	$hasil = hitungTopsisData($kriteria, $bobotMap, $m['X'], $m['alt']);
	$data = $hasil['data'];

	// Simpan hasil akhir ke tabel topsis_hasil (terpisah dari tabel master topsis_alternatif)
	$upd = $db->prepare("insert into topsis_hasil (id_alternatif, jarak_positif, jarak_negatif, nilai_preferensi, peringkat, keterangan, diproses_pada)
		values (?,?,?,?,?,?, now())
		on duplicate key update jarak_positif=values(jarak_positif), jarak_negatif=values(jarak_negatif),
			nilai_preferensi=values(nilai_preferensi), peringkat=values(peringkat), keterangan=values(keterangan), diproses_pada=now()");
	foreach($data as $d){
		$upd->execute(array($d['id'], $d['dplus'], $d['dmin'], $d['v'], $d['rank'], $d['ket']));
	}
	// Karyawan yang belum lengkap nilainya -> ditandai belum dinilai, tidak diikutkan peringkat
	$updBelum = $db->prepare("insert into topsis_hasil (id_alternatif, keterangan, diproses_pada)
		values (?, 'Belum Dinilai', now())
		on duplicate key update jarak_positif=0, jarak_negatif=0, nilai_preferensi=0, peringkat=0, keterangan='Belum Dinilai', diproses_pada=now()");
	foreach($belum as $b){
		$updBelum->execute(array($b['id_alternatif']));
	}

	return array(
		'kriteria' => $kriteria,
		'data'     => $data,
		'belum'    => $belum,
		'aplus'    => $hasil['aplus'],
		'amin'     => $hasil['amin'],
		'pembagi'  => $hasil['pembagi']
	);
}
?>
