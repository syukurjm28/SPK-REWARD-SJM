<?php
include "header.php";
include_once "topsis.php";
include_once "entropy.php";

$err = ''; $info = '';
$alpha = isset($_POST['alpha']) ? (float)$_POST['alpha'] : (isset($_GET['alpha']) ? (float)$_GET['alpha'] : 0.5);
if($alpha < 0 || $alpha > 1){ $alpha = 0.5; }

if($_SERVER['REQUEST_METHOD'] == 'POST' && (isset($_POST['hitung']) || isset($_POST['terapkan']) || isset($_POST['pulihkan']) || isset($_POST['perbaiki']))){
	if(!spk_csrf_valid()){
		$err = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
	} else if(isset($_POST['hitung'])){
		$r = hitungDanSimpanEntropi($db, $alpha);
		if($r['jumlah_data'] < 2){
			$err = 'Butuh minimal 2 karyawan dengan penilaian lengkap agar perhitungan Entropy bermakna.';
		} else {
			$info = 'Bobot Entropy berhasil dihitung dari '.$r['jumlah_data'].' data penilaian karyawan yang lengkap.';
		}
	} else if(!$spk_admin){
		$err = 'Hanya Admin yang dapat menerapkan atau memulihkan bobot.';
	} else if(isset($_POST['perbaiki'])){
		$jml = entropiPerbaikiStatusLegacy($db);
		$info = $jml > 0 ? "Status bobot dicatat untuk $jml kriteria. Bobot subjektif asli kini tersimpan dan bisa dipulihkan; bobot resmi tidak berubah." : 'Tidak ada status yang perlu diperbaiki.';
	} else if(isset($_POST['terapkan'])){
		$jml = terapkanBobotGabungan($db);
		if($jml == -2){ $err = 'Skema database belum dimigrasi. Jalankan "php tools/migrasi-skema.php" (atau db/migrasi-perbaikan.sql) sekali.'; }
		else if($jml == -1){ $err = 'Bobot Fair-TOPSIS sedang diterapkan di atas bobot ini. Pulihkan bobot awal di menu Fair-TOPSIS dulu, baru ubah bobot Entropy.'; }
		else if($jml == 0){ $err = 'Belum ada hasil perhitungan Entropy untuk diterapkan. Klik "Hitung Bobot Entropy" dulu.'; }
		else { $info = "Bobot gabungan berhasil diterapkan ke $jml kriteria. Bobot sebelumnya tersimpan dan dapat dipulihkan. Jalankan Eksekusi Perangkingan untuk melihat dampaknya pada hasil."; }
	} else if(isset($_POST['pulihkan'])){
		$jml = pulihkanBobotAwalEntropi($db);
		if($jml == -2){ $err = 'Skema database belum dimigrasi. Jalankan "php tools/migrasi-skema.php" sekali.'; }
		else if($jml == -1){ $err = 'Bobot Fair-TOPSIS sedang diterapkan di atas bobot ini. Pulihkan bobot awal di menu Fair-TOPSIS dulu.'; }
		else if($jml == 0){ $err = 'Tidak ada bobot Entropy yang sedang diterapkan.'; }
		else { $info = "Bobot awal dipulihkan untuk $jml kriteria. Jalankan Eksekusi Perangkingan lagi untuk memperbarui hasil."; }
	}
}

$snapshot = bobotEntropiTerakhir($db);
$legacy = entropiDeteksiLegacy($db); // bobot Entropy diterapkan di versi lama (belum tercatat)?
$skemaBaru = entropiSkemaBaru($db);
$terapan = entropiDiterapkan($db);          // bobot Entropy sedang jadi bobot resmi?
$adilAktif = count(adilDiterapkan($db)) > 0; // Fair-TOPSIS sedang diterapkan di atasnya?
$bobotResmi = array();
foreach($db->query("select id_kriteria, bobot_kriteria from topsis_kriteria")->fetchAll(PDO::FETCH_ASSOC) as $r){ $bobotResmi[$r['id_kriteria']] = (float)$r['bobot_kriteria']; }
$snapBeda = false; // snapshot dihitung ulang setelah penerapan?
if(count($terapan) > 0 && !$adilAktif){
	foreach($snapshot as $sn){ if(isset($bobotResmi[$sn['id_kriteria']]) && abs($bobotResmi[$sn['id_kriteria']] - (float)$sn['bobot_gabungan']) > 1e-9){ $snapBeda = true; } }
}

spk_head('ai', 'Pembobotan Kriteria', 'Bobot objektif (metode Entropy) digabung dengan bobot subjektif Admin, untuk mengurangi bias penentuan bobot.',
	spk_btn('kriteria.php', 'Kelola Kriteria', 'krit').' '.spk_btn('sensitivitas.php', 'Analisis Sensitivitas', 'rank'));

if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php }
if($info != ''){ ?><div class="alert al-g"><?php echo h($info) ?></div><?php }
?>

<div class="panel">
	<h4>Apa itu bobot Entropy?</h4>
	<p class="muted" style="line-height:1.7">
		Selama ini bobot tiap kriteria murni ditentukan subjektif oleh Admin di menu Kriteria. Metode <b>Entropy</b>
		menghitung bobot secara objektif dari data penilaian yang sudah ada: kriteria yang nilainya cenderung seragam
		antar karyawan (kurang membedakan siapa yang unggul) otomatis diberi bobot kecil, sedangkan kriteria yang
		nilainya paling bervariasi (paling membedakan) diberi bobot besar. Bobot ini lalu <b>digabung</b> dengan bobot
		subjektif Admin memakai rata-rata terbobot, supaya keputusan tetap mempertimbangkan kebijakan manajemen
		sekaligus didukung bukti statistik dari data riil.
	</p>
	<form method="post" style="margin-top:14px">
		<?php echo spk_csrf_field() ?>
		<label style="display:block;margin-bottom:8px;font-weight:600">Porsi bobot subjektif Admin (alpha): <span id="alphaVal"><?php echo number_format($alpha, 2) ?></span></label>
		<input type="range" name="alpha" min="0" max="1" step="0.05" value="<?php echo $alpha ?>"
			oninput="document.getElementById('alphaVal').textContent = parseFloat(this.value).toFixed(2)" style="width:100%;max-width:420px">
		<p class="muted" style="margin:8px 0 16px">alpha = 1 artinya sepenuhnya memakai bobot Admin; alpha = 0 artinya sepenuhnya memakai bobot Entropy (objektif); 0,5 = seimbang.</p>
		<button type="submit" name="hitung" value="1" class="btn btn-p">Hitung Bobot Entropy</button>
	</form>
</div>

<?php if(count($snapshot) > 0){ ?>
<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th>Kriteria</th><th class="r">Bobot Subjektif</th><th class="r">Bobot Entropi (objektif)</th><th class="r">Bobot Gabungan</th></tr></thead>
		<tbody>
		<?php foreach($snapshot as $s){ ?>
		<tr>
			<td><?php echo h($s['nama_kriteria']) ?></td>
			<td class="r"><?php echo number_format($s['bobot_subjektif'], 4) ?></td>
			<td class="r"><?php echo number_format($s['bobot_entropi'], 4) ?></td>
			<td class="r"><b><?php echo number_format($s['bobot_gabungan'], 4) ?></b></td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
</div></div>
<p class="muted" style="margin:10px 0 18px">Dihitung terakhir: <?php echo date('d-m-Y H:i', strtotime($snapshot[0]['dihitung_pada'])) ?>, alpha=<?php echo number_format($snapshot[0]['alpha'], 2) ?></p>

<?php if($legacy !== null){ ?>
<div class="alert al-y" style="line-height:1.7">
	<b>Terdeteksi bobot gabungan yang diterapkan sebelum pelacakan bobot awal ada.</b> Bobot yang berlaku saat ini sama dengan bobot gabungan di snapshot, dan bobot subjektif asli
	(<?php echo h(implode(' / ', array_map(function($x){ return number_format($x, 2); }, array_values($legacy)))) ?>) hanya tersisa di snapshot.
	Perhitungan Entropy berikutnya akan otomatis mencatat status ini lebih dulu agar bobot asli tidak tertimpa, tetapi Anda juga bisa mencatatnya sekarang.
	<?php if($spk_admin){ ?><form method="post" style="margin-top:10px"><?php echo spk_csrf_field() ?><input type="hidden" name="alpha" value="<?php echo $alpha ?>"><button type="submit" name="perbaiki" value="1" class="btn btn-p">Catat Status Bobot Awal</button></form><?php } ?>
</div>
<?php } ?>
<div class="panel">
	<h4>Terapkan ke sistem</h4>
	<?php if(!$skemaBaru){ ?>
	<div class="alert al-y">Skema database belum dimigrasi sehingga penerapan bobot dinonaktifkan agar bobot subjektif asli tidak tertimpa. Jalankan <code>php tools/migrasi-skema.php</code> (atau <code>db/migrasi-perbaikan.sql</code> di phpMyAdmin) sekali.</div>
	<?php } else { ?>
	<p class="muted" style="margin-bottom:14px;line-height:1.7">
		Bobot kriteria di menu Kriteria akan diganti dengan <b>bobot gabungan</b> di atas. <b>Bobot sebelumnya disimpan</b> sehingga dapat
		dipulihkan kapan saja, dan perhitungan Entropy berikutnya tetap memakai bobot subjektif asli itu sebagai dasar (tidak bergeser setiap kali dihitung ulang).
		Hasil perangkingan TOPSIS &amp; SAW sebelumnya tidak berubah sampai Anda menjalankan <b>Eksekusi Perangkingan</b> lagi.
	</p>
	<?php if(count($terapan) > 0){ ?>
	<p style="margin-bottom:12px">Status: <span class="badge b-top">bobot gabungan sedang diterapkan</span></p>
	<?php if($snapBeda){ ?><div class="alert al-y">Snapshot di atas dihitung ulang setelah penerapan terakhir, sehingga berbeda dari bobot resmi saat ini. Tekan <b>Terapkan</b> lagi untuk memperbarui bobot resmi.</div><?php } ?>
	<div class="tw" style="margin-bottom:14px"><table class="t">
		<thead><tr><th>Kriteria</th><th class="r">Bobot awal (sebelum diterapkan)</th><th class="r">Bobot resmi saat ini</th></tr></thead>
		<tbody>
		<?php foreach($snapshot as $sn){ if(!isset($terapan[$sn['id_kriteria']])){ continue; } ?>
		<tr><td><?php echo h($sn['nama_kriteria']) ?></td><td class="r"><?php echo number_format($terapan[$sn['id_kriteria']], 4) ?></td><td class="r"><b><?php echo number_format($bobotResmi[$sn['id_kriteria']], 4) ?></b></td></tr>
		<?php } ?>
		</tbody>
	</table></div>
	<?php } else { ?>
	<p style="margin-bottom:12px">Status: <span class="badge b-none">belum diterapkan</span></p>
	<?php } ?>
	<?php if($adilAktif){ ?>
	<div class="alert al-y">Bobot <b>Fair-TOPSIS</b> sedang diterapkan di atas bobot ini. Pulihkan bobot awal di menu <a href="fair-topsis.php">Fair-TOPSIS</a> dulu sebelum menerapkan atau memulihkan bobot Entropy.</div>
	<?php } else if($spk_admin){ ?>
	<form method="post" style="display:flex;gap:10px;flex-wrap:wrap">
		<?php echo spk_csrf_field() ?>
		<input type="hidden" name="alpha" value="<?php echo $alpha ?>">
		<button type="submit" name="terapkan" value="1" class="btn btn-d" onclick="return confirm('Terapkan bobot gabungan ini sebagai bobot resmi kriteria? Bobot sebelumnya tersimpan dan bisa dipulihkan.');"><?php echo count($terapan) > 0 ? 'Terapkan Ulang Bobot Gabungan' : 'Terapkan Bobot Gabungan' ?></button>
		<?php if(count($terapan) > 0){ ?>
		<button type="submit" name="pulihkan" value="1" class="btn" onclick="return confirm('Kembalikan bobot resmi ke bobot awal sebelum diterapkan?');">Pulihkan Bobot Awal</button>
		<?php } ?>
	</form>
	<?php } else { ?>
	<p class="muted">Hanya Admin yang dapat menerapkan atau memulihkan bobot.</p>
	<?php } ?>
	<?php } ?>
</div>
<?php } else { ?>
<div class="panel empty">Belum ada perhitungan Entropy. Klik "Hitung Bobot Entropy" di atas.</div>
<?php } ?>

<?php include "footer.php"; ?>
