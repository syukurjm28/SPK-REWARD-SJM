<?php
// =====================================================================
// INOVASI: Pembobotan kriteria objektif dengan metode ENTROPY (Shannon),
// dikombinasikan dengan bobot subjektif yang diinput Admin di menu Kriteria.
//
// Latar belakang masalah yang dijawab fitur ini: bobot kriteria pada SPK ini
// selama ini murni ditentukan subjektif oleh Admin, sehingga rawan bias
// penilai. Metode Entropy menghitung bobot SECARA OBJEKTIF dari sebaran
// nilai riil tiap kriteria pada data penilaian - kriteria yang nilainya
// seragam antar karyawan (kurang informatif untuk membedakan) otomatis
// diberi bobot lebih kecil, dan kriteria yang nilainya paling bervariasi
// (paling diskriminatif) diberi bobot lebih besar. Bobot subjektif & objektif
// lalu digabung memakai rata-rata terbobot (parameter alpha).
// =====================================================================

// Fungsi murni (tanpa DB): hitung bobot Entropy dari matriks keputusan $X
// untuk alternatif yang datanya lengkap ($alt). Mengembalikan peta
// [id_kriteria => bobot_entropi] yang sudah ternormalisasi (jumlah = 1).
function hitungBobotEntropiData($kriteria, $X, $alt){
	$n = count($alt);
	$bobot = array();
	if($n == 0 || count($kriteria) == 0){
		foreach($kriteria as $k){ $bobot[$k['id_kriteria']] = 0; }
		return $bobot;
	}

	$k_const = ($n > 1) ? 1 / log($n) : 0; // konstanta k = 1/ln(n); jika n=1, entropi tidak bermakna

	$diversitas = array();
	foreach($kriteria as $krit){
		$idk = $krit['id_kriteria'];
		$sumKolom = 0;
		foreach($alt as $a){ $sumKolom += $X[$a['id_alternatif']][$idk]; }

		$entropi = 0;
		if($sumKolom > 0){
			foreach($alt as $a){
				$p = $X[$a['id_alternatif']][$idk] / $sumKolom;
				if($p > 0){ $entropi += $p * log($p); }
			}
			$entropi = -$k_const * $entropi;
		}
		// Derajat diversifikasi: makin kecil entropi (nilai makin bervariasi antar karyawan),
		// makin besar derajat diversifikasinya -> makin layak diberi bobot besar.
		$diversitas[$idk] = 1 - $entropi;
	}

	$totalDiv = array_sum($diversitas);
	foreach($kriteria as $krit){
		$idk = $krit['id_kriteria'];
		$bobot[$idk] = ($totalDiv > 0) ? ($diversitas[$idk] / $totalDiv) : (1 / count($kriteria));
	}
	return $bobot;
}

// Wrapper DB: hitung bobot Entropy dari data penilaian saat ini, gabungkan dengan bobot
// subjektif (rata-rata terbobot, parameter $alpha = porsi bobot subjektif, 0..1),
// lalu simpan snapshot-nya ke tabel topsis_bobot_entropi untuk ditelusuri/dilampirkan di laporan.
function hitungDanSimpanEntropi($db, $alpha = 0.5){
	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$m = ambilMatriksPenilaian($db, $kriteria, $altRows);

	$bobotEntropi = hitungBobotEntropiData($kriteria, $m['X'], $m['alt']);

	$totalSubjektif = 0;
	foreach($kriteria as $k){ $totalSubjektif += (float)$k['bobot_kriteria']; }
	if($totalSubjektif <= 0){ $totalSubjektif = 1; }

	$alpha = max(0, min(1, (float)$alpha));
	$hasil = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$subjNorm = (float)$k['bobot_kriteria'] / $totalSubjektif;
		$obj = isset($bobotEntropi[$idk]) ? $bobotEntropi[$idk] : 0;
		$gabungan = $alpha * $subjNorm + (1 - $alpha) * $obj;
		$hasil[] = array(
			'id_kriteria' => $idk,
			'nama_kriteria' => $k['nama_kriteria'],
			'subjektif' => $subjNorm,
			'entropi' => $obj,
			'gabungan' => $gabungan
		);
	}

	$upd = $db->prepare("insert into topsis_bobot_entropi (id_kriteria, bobot_subjektif, bobot_entropi, bobot_gabungan, alpha, dihitung_pada)
		values (?,?,?,?,?, now())
		on duplicate key update bobot_subjektif=values(bobot_subjektif), bobot_entropi=values(bobot_entropi),
			bobot_gabungan=values(bobot_gabungan), alpha=values(alpha), dihitung_pada=now()");
	foreach($hasil as $h){
		$upd->execute(array($h['id_kriteria'], $h['subjektif'], $h['entropi'], $h['gabungan'], $alpha));
	}

	return array('hasil' => $hasil, 'alpha' => $alpha, 'jumlah_data' => count($m['alt']), 'belum' => $m['belum']);
}

function bobotEntropiTerakhir($db){
	return $db->query("select e.*, k.nama_kriteria from topsis_bobot_entropi e
		join topsis_kriteria k on k.id_kriteria = e.id_kriteria
		order by e.id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
}

// Terapkan bobot gabungan (hasil Entropy + subjektif) sebagai bobot resmi di topsis_kriteria,
// supaya langsung dipakai pada eksekusi perangkingan berikutnya.
function terapkanBobotGabungan($db){
	$rows = $db->query("select * from topsis_bobot_entropi")->fetchAll(PDO::FETCH_ASSOC);
	$upd = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
	foreach($rows as $r){
		$upd->execute(array($r['bobot_gabungan'], $r['id_kriteria']));
	}
	return count($rows);
}
?>
