<?php
include "config.php";
session_start();
if(!isset($_SESSION['username'])){
	header("Location: login.php");
	exit;
}
// Laporan ini berisi nama & skor SEMUA karyawan, jadi akun berhak-akses 'Karyawan'
// (hanya boleh melihat datanya sendiri lewat profil-saya.php) tidak boleh membukanya.
if($_SESSION['hak_akses'] == 'Karyawan'){
	header("Location: profil-saya.php");
	exit;
}
include_once "topsis.php";
include_once "saw.php";
include_once "ai.php";
include_once "hibrida_lib.php";

$judul = array(
	'gabungan'        => 'Nilai Perangkingan (TOPSIS)',
	'sangatlayak'     => 'Karyawan Yang Sangat Layak Mendapatkan Bonus',
	'layak'           => 'Karyawan Yang Layak Mendapatkan Bonus',
	'dipertimbangkan' => 'Karyawan Yang Dipertimbangkan Mendapatkan Bonus',
	'tidaklayak'      => 'Karyawan Yang Tidak Layak Mendapatkan Bonus',
	'hibrida'         => 'Konsensus Analisis Hibrida (TOPSIS, SAW, WP, VIKOR)'
);
$filterKet = array(
	'sangatlayak'     => 'Sangat Layak',
	'layak'           => 'Layak',
	'dipertimbangkan' => 'Dipertimbangkan',
	'tidaklayak'      => 'Tidak Layak'
);
function lh($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$kategori = isset($_GET['kategori']) ? $_GET['kategori'] : '';
$valid = isset($judul[$kategori]);
if($valid){
	$tanggal = date('d-m-Y');
	// Laporan 'hibrida' dibaca dari lap_hibrida() (hibrida_lib.php), tidak perlu hitungTopsis().
	if($kategori != 'hibrida'){
		$t = hitungTopsis($db);
		// hitungTopsis() menyimpan hasil terbaru ke topsis_hasil; SAW ikut disegarkan supaya
		// Perbandingan Metode tidak membandingkan TOPSIS baru dengan SAW dari data yang lebih lama
		// (execute-rangking.php & analisis-ai.php sudah menghitung keduanya sekaligus).
		try { hitungSAW($db); } catch (Throwable $e) { /* laporan tetap harus bisa dicetak */ }
		$kriteria = $t['kriteria'];
		$insightAI = ($kategori == 'gabungan') ? ai_insightTerakhir($db) : null;
	}
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8"/>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo $valid ? lh($judul[$kategori]) : 'Laporan' ?> | SPK Sukses Mandiri</title>
	<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
	<link href="css/modern.css" rel="stylesheet">
</head>
<body class="rpt-body">
<div class="rpt">
<?php if(!$valid){ ?>
	<p class="empty">Kategori laporan tidak dikenali.</p>
<?php } else { ?>
	<div class="rpt-bar no-print">
		<button type="button" class="btn btn-p" onclick="window.print()">Cetak Laporan</button>
	</div>

	<header class="kop">
		<span class="logo"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V10l5 3V10l5 3V6h4v15"/></svg></span>
		<div>
			<h1><?php echo $kategori == 'hibrida' ? 'Laporan Konsensus Analisis Hibrida' : 'Laporan Perangkingan SPK Penerima Reward Bonus - Metode TOPSIS'; ?></h1>
			<p>Pabrik Plastik "Sukses Mandiri"<?php if($kategori == 'gabungan'){ ?> &middot; Periode <?php echo $tanggal ?><?php } ?></p>
		</div>
	</header>

	<?php if($kategori == 'hibrida'){ ?>
	<?php lap_hibrida($db); ?>
	<?php } else { ?>

	<?php if($kategori == 'gabungan'){ ?>
	<h2>Nilai Dasar</h2>
	<div class="tw"><table class="t">
		<thead><tr>
			<th width="50">No</th><th>Nama Karyawan</th>
			<?php foreach($kriteria as $k){ ?><th class="c"><?php echo lh($k['nama_kriteria']) ?></th><?php } ?>
		</tr></thead>
		<tbody>
			<?php $nox = 1; foreach($t['data'] as $d){ ?>
			<tr>
				<td><?php echo $nox++ ?></td>
				<td><?php echo lh($d['nama']) ?></td>
				<?php foreach($kriteria as $k){ ?><td class="c"><?php echo lh($d['x'][$k['id_kriteria']] + 0) ?></td><?php } ?>
			</tr>
			<?php } ?>
		</tbody>
	</table></div>
	<?php } ?>

	<h2><?php echo lh($judul[$kategori]) ?></h2>
	<div class="tw"><table class="t">
		<thead><tr>
			<th width="80">Peringkat</th><th>Nama Karyawan</th>
			<th class="r">D+</th><th class="r">D-</th><th class="r">Nilai V</th><th>Keterangan</th>
		</tr></thead>
		<tbody>
			<?php $ada = false; foreach($t['data'] as $d){
				if($kategori != 'gabungan' && $d['ket'] != $filterKet[$kategori]) continue;
				$ada = true; ?>
			<tr>
				<td class="c"><?php echo $d['rank'] ?></td>
				<td><?php echo lh($d['nama']) ?></td>
				<td class="r"><?php echo number_format($d['dplus'], 4) ?></td>
				<td class="r"><?php echo number_format($d['dmin'], 4) ?></td>
				<td class="r"><?php echo number_format($d['v'], 4) ?></td>
				<td><?php echo badgeKet($d['ket']) ?></td>
			</tr>
			<?php }
			if(!$ada){ ?><tr><td colspan="6" class="empty">Tidak ada karyawan pada kategori ini.</td></tr><?php } ?>
		</tbody>
	</table></div>

	<?php if($kategori == 'gabungan' && $insightAI){ ?>
	<h2>Catatan Analisis<?php echo $insightAI['sumber'] === 'ai' ? ' (Generative AI)' : ''; ?></h2>
	<p style="line-height:1.7"><?php echo nl2br(lh($insightAI['konten'])) ?></p>
	<?php } ?>
	<?php } ?>

	<div class="ttd">
		Purwokerto, <?php echo $tanggal ?><br>
		Mengetahui,
		<div class="gap"></div>
		<b>Syukur Jaya Mendrofa</b><br>Pimpinan
	</div>
<?php } ?>
</div>
</body>
</html>
