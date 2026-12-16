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
	// PERBAIKAN: bobot subjektif dasar TIDAK lagi dibaca mentah dari bobot_kriteria, sebab setelah bobot
	// gabungan diterapkan kolom itu sudah berisi bobot hasil Entropy - menghitung ulang darinya akan
	// mencampur bobot gabungan dengan dirinya sendiri (drift) dan menghilangkan bobot subjektif asli.
	entropiPerbaikiStatusLegacy($db); // sembuhkan keadaan warisan dulu agar bobot subjektif asli tidak tertimpa
	$dasar = bobotSubjektifDasar($db, $kriteria);
	$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$m = ambilMatriksPenilaian($db, $kriteria, $altRows);

	$bobotEntropi = hitungBobotEntropiData($kriteria, $m['X'], $m['alt']);

	$totalSubjektif = 0;
	foreach($kriteria as $k){ $totalSubjektif += $dasar[$k['id_kriteria']]; }
	if($totalSubjektif <= 0){ $totalSubjektif = 1; }

	$alpha = max(0, min(1, (float)$alpha));
	$hasil = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		$subjNorm = $dasar[$idk] / $totalSubjektif;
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

// ---------------------------------------------------------------------
// Status penerapan bobot & bobot subjektif dasar.
//
// Dua modul dapat menjadikan bobotnya sebagai bobot resmi (topsis_kriteria.bobot_kriteria):
// Entropy (halaman Pembobotan) dan Fair-TOPSIS. Masing-masing MENYIMPAN bobot resmi sebelumnya
// (bobot_awal) dan bisa memulihkannya. Keduanya boleh bertumpuk dengan urutan Entropy -> Fair
// (Fair dihitung dari bobot gabungan Entropy), dan dilepas berurutan terbalik (Fair dulu, lalu Entropy),
// sehingga bobot subjektif asli selalu dapat dikembalikan.
// ---------------------------------------------------------------------
function entropiSkemaBaru($db){
	try { $db->query("select bobot_awal, diterapkan from topsis_bobot_entropi limit 1"); return true; }
	catch(Exception $e){ return false; }
}

// [id_kriteria => bobot_awal mentah] bila bobot Entropy sedang diterapkan; kosong bila tidak.
function entropiDiterapkan($db){
	if(!entropiSkemaBaru($db)){ return array(); }
	$o = array();
	foreach($db->query("select id_kriteria, bobot_awal from topsis_bobot_entropi where diterapkan = 1 and bobot_awal is not null")->fetchAll(PDO::FETCH_ASSOC) as $r){
		$o[$r['id_kriteria']] = (float)$r['bobot_awal'];
	}
	return $o;
}

// [id_kriteria => bobot_awal mentah] bila bobot Fair-TOPSIS sedang diterapkan; kosong bila tidak.
function adilDiterapkan($db){
	$o = array();
	try {
		foreach($db->query("select id_kriteria, bobot_awal from topsis_bobot_adil where diterapkan = 1")->fetchAll(PDO::FETCH_ASSOC) as $r){
			$o[$r['id_kriteria']] = (float)$r['bobot_awal'];
		}
	} catch(Exception $e){ }
	return $o;
}

// ---------------------------------------------------------------------
// KEADAAN WARISAN: bobot gabungan Entropy yang diterapkan pada versi lama (sebelum pelacakan
// bobot_awal ada). Cirinya: tidak ada yang bertanda "diterapkan", tetapi bobot yang berlaku
// (bobot resmi, atau bobot_awal Fair-TOPSIS bila Fair sedang diterapkan di atasnya) SAMA dengan
// bobot_gabungan di snapshot, dan berbeda dari bobot_subjektif di snapshot. Dalam keadaan ini
// satu-satunya catatan bobot subjektif asli adalah kolom bobot_subjektif di snapshot - dan
// menghitung ulang Entropy tanpa penanganan khusus akan MENIMPA-nya dengan bobot Entropy.
// Mengembalikan [id_kriteria => bobot_subjektif] bila terdeteksi, atau null.
// ---------------------------------------------------------------------
function entropiDeteksiLegacy($db){
	if(!entropiSkemaBaru($db)){ return null; }
	if(count(entropiDiterapkan($db)) > 0){ return null; }
	$snap = $db->query("select id_kriteria, bobot_subjektif, bobot_gabungan from topsis_bobot_entropi order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	if(count($snap) == 0){ return null; }
	$berlaku = adilDiterapkan($db); // bobot dasar Fair = bobot resmi sebelum Fair diterapkan
	if(count($berlaku) == 0){
		foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ $berlaku[$r['id_kriteria']] = (float)$r['bobot_kriteria']; }
	}
	$beda = false; $o = array();
	foreach($snap as $r){
		$id = $r['id_kriteria'];
		if(!isset($berlaku[$id]) || abs($berlaku[$id] - (float)$r['bobot_gabungan']) > 1e-6){ return null; }
		if(abs($berlaku[$id] - (float)$r['bobot_subjektif']) > 1e-6){ $beda = true; }
		$o[$id] = (float)$r['bobot_subjektif'];
	}
	return $beda ? $o : null;
}

// Catat keadaan warisan sebagai "diterapkan" dengan bobot_awal = bobot subjektif asli dari snapshot
// (disimpan ternormalisasi; bobot kriteria dirancang berjumlah 1). TIDAK mengubah bobot resmi.
// Mengembalikan jumlah kriteria yang diperbaiki (0 bila tidak ada keadaan warisan).
function entropiPerbaikiStatusLegacy($db){
	$leg = entropiDeteksiLegacy($db);
	if($leg === null){ return 0; }
	$st = $db->prepare("update topsis_bobot_entropi set bobot_awal=?, diterapkan=1 where id_kriteria=?");
	foreach($leg as $id => $w){ $st->execute(array($w, $id)); }
	return count($leg);
}

// Bobot subjektif dasar (mentah) per kriteria. Prioritas: bobot_awal Entropy (paling dalam di tumpukan,
// = bobot subjektif asli) -> bobot subjektif dari keadaan warisan -> bobot_awal Fair-TOPSIS -> bobot_kriteria
// saat ini (belum ada yang diterapkan).
function bobotSubjektifDasar($db, $kriteria){
	$e = entropiDiterapkan($db); $a = adilDiterapkan($db);
	$leg = (count($e) == 0) ? entropiDeteksiLegacy($db) : null; // hanya-baca; tidak mengubah database
	$o = array();
	foreach($kriteria as $k){
		$id = $k['id_kriteria'];
		if(isset($e[$id])){ $o[$id] = $e[$id]; }
		else if($leg !== null && isset($leg[$id])){ $o[$id] = $leg[$id]; }
		else if(isset($a[$id])){ $o[$id] = $a[$id]; }
		else { $o[$id] = (float)$k['bobot_kriteria']; }
	}
	return $o;
}

// Terapkan bobot gabungan (hasil Entropy + subjektif) sebagai bobot resmi di topsis_kriteria.
// Bobot resmi SEBELUMNYA disimpan di bobot_awal (hanya pada penerapan pertama - menerapkan ulang
// tidak menimpa bobot awal) sehingga bisa dipulihkan dengan pulihkanBobotAwalEntropi().
// Mengembalikan jumlah kriteria yang diterapkan, atau: 0 = belum ada snapshot, -1 = Fair-TOPSIS sedang
// diterapkan (lepas dulu), -2 = skema belum dimigrasi (jalankan tools/migrasi-skema.php).
function terapkanBobotGabungan($db){
	if(!entropiSkemaBaru($db)){ return -2; }
	entropiPerbaikiStatusLegacy($db);
	if(count(adilDiterapkan($db)) > 0){ return -1; }
	$rows = $db->query("select * from topsis_bobot_entropi")->fetchAll(PDO::FETCH_ASSOC);
	if(count($rows) == 0){ return 0; }
	$cur = array();
	foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ $cur[$r['id_kriteria']] = (float)$r['bobot_kriteria']; }
	$db->beginTransaction();
	try {
		$setAwal = $db->prepare("update topsis_bobot_entropi set bobot_awal=?, diterapkan=1 where id_kriteria=?");
		$upd = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
		$n = 0;
		foreach($rows as $r){
			if(!isset($cur[$r['id_kriteria']])){ continue; }
			if((int)$r['diterapkan'] != 1 || $r['bobot_awal'] === null){ $setAwal->execute(array($cur[$r['id_kriteria']], $r['id_kriteria'])); }
			$upd->execute(array($r['bobot_gabungan'], $r['id_kriteria']));
			$n++;
		}
		$db->commit();
	} catch(Exception $e){ $db->rollBack(); throw $e; }
	return $n;
}

// Kembalikan bobot resmi ke nilai sebelum bobot gabungan diterapkan.
// Mengembalikan jumlah kriteria yang dipulihkan, atau -1 bila Fair-TOPSIS sedang diterapkan di atasnya.
function pulihkanBobotAwalEntropi($db){
	if(!entropiSkemaBaru($db)){ return -2; }
	entropiPerbaikiStatusLegacy($db);
	if(count(adilDiterapkan($db)) > 0){ return -1; }
	$rows = $db->query("select id_kriteria, bobot_awal from topsis_bobot_entropi where diterapkan = 1 and bobot_awal is not null")->fetchAll(PDO::FETCH_ASSOC);
	$db->beginTransaction();
	try {
		$upd = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
		$fl = $db->prepare("update topsis_bobot_entropi set diterapkan=0, bobot_awal=null where id_kriteria=?");
		foreach($rows as $r){ $upd->execute(array($r['bobot_awal'], $r['id_kriteria'])); $fl->execute(array($r['id_kriteria'])); }
		$db->commit();
	} catch(Exception $e){ $db->rollBack(); throw $e; }
	return count($rows);
}
?>
