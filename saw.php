<?php
// INOVASI: metode pembanding SAW (Simple Additive Weighting).
// Dipakai di perbandingan.php untuk menguji apakah hasil TOPSIS konsisten
// dengan metode lain yang dihitung dari data mentah yang SAMA
// (tabel topsis_penilaian - satu sumber data untuk semua metode).

function keteranganSAW($v){
	// Skala sama dengan TOPSIS karena nilai V keduanya berada di rentang 0..1
	if($v >= 0.75) return "Sangat Layak";
	if($v >= 0.50) return "Layak";
	if($v >= 0.25) return "Dipertimbangkan";
	return "Tidak Layak";
}

function hitungSAW($db){
	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);

	$X = array();
	$nilaiRows = $db->query("select * from topsis_penilaian")->fetchAll(PDO::FETCH_ASSOC);
	foreach($nilaiRows as $n){
		$X[$n['id_alternatif']][$n['id_kriteria']] = (float)$n['nilai_penilaian'];
	}

	$totalBobot = 0;
	foreach($kriteria as $k){ $totalBobot += (float)$k['bobot_kriteria']; }
	if($totalBobot <= 0){ $totalBobot = 1; }

	$alt = array(); $belum = array();
	foreach($altRows as $a){
		$lengkap = count($kriteria) > 0;
		foreach($kriteria as $k){
			if(!isset($X[$a['id_alternatif']][$k['id_kriteria']])){ $lengkap = false; break; }
		}
		if($lengkap){ $alt[] = $a; } else { $belum[] = $a; }
	}

	// Nilai maksimum tiap kriteria (semua kriteria di sistem ini bersifat benefit:
	// makin tinggi nilainya makin baik, sesuai desain topsis_sub_kriteria)
	$maksimum = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$kolom = array();
		foreach($alt as $a){ $kolom[] = $X[$a['id_alternatif']][$idk]; }
		$maksimum[$idk] = (count($kolom) > 0 && max($kolom) > 0) ? max($kolom) : 1;
	}

	// Normalisasi (R) lalu skor akhir V = sigma(bobot_ternormalisasi * r)
	$data = array();
	foreach($alt as $a){
		$ida = $a['id_alternatif'];
		$row = array('id'=>$ida, 'nama'=>$a['nama_alternatif'], 'x'=>array(), 'r'=>array());
		$v = 0;
		foreach($kriteria as $k){
			$idk = $k['id_kriteria'];
			$x = $X[$ida][$idk];
			$r = $x / $maksimum[$idk];
			$row['x'][$idk] = $x;
			$row['r'][$idk] = $r;
			$v += $r * ((float)$k['bobot_kriteria'] / $totalBobot);
		}
		$row['v']   = $v;
		$row['ket'] = keteranganSAW($v);
		$data[] = $row;
	}

	usort($data, function($a, $b){
		if($a['v'] == $b['v']) return 0;
		return ($a['v'] < $b['v']) ? 1 : -1;
	});
	foreach($data as $i => $d){ $data[$i]['rank'] = $i + 1; }

	$upd = $db->prepare("insert into saw_hasil (id_alternatif, nilai_utility, peringkat, keterangan, diproses_pada)
		values (?,?,?,?, now())
		on duplicate key update nilai_utility=values(nilai_utility), peringkat=values(peringkat), keterangan=values(keterangan), diproses_pada=now()");
	foreach($data as $d){
		$upd->execute(array($d['id'], $d['v'], $d['rank'], $d['ket']));
	}
	$updBelum = $db->prepare("insert into saw_hasil (id_alternatif, keterangan, diproses_pada)
		values (?, 'Belum Dinilai', now())
		on duplicate key update nilai_utility=0, peringkat=0, keterangan='Belum Dinilai', diproses_pada=now()");
	foreach($belum as $b){
		$updBelum->execute(array($b['id_alternatif']));
	}

	return array('kriteria'=>$kriteria, 'data'=>$data, 'belum'=>$belum);
}
?>
