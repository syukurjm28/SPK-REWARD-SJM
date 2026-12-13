<?php
include "config.php";
session_start();
if(!isset($_SESSION['username'])){
	header("Location: login.php");
	exit;
}
// Catatan: halaman ini SENGAJA tetap bisa dibuka akun berhak-akses 'Karyawan' juga -
// isinya hanya rubrik kriteria/indikator penilaian (tanpa nama atau skor karyawan
// manapun), jadi transparan dan aman diketahui semua pihak, beda dengan laporan.php.
function lh($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
$sub = $db->prepare("select * from topsis_sub_kriteria where id_kriteria=? order by nilai_sub_kriteria desc");
$totalBobot = 0;
foreach($kriteria as $k){ $totalBobot += (float)$k['bobot_kriteria']; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8"/>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Panduan Penilaian Kinerja Karyawan | SPK Sukses Mandiri</title>
	<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
	<link href="css/modern.css" rel="stylesheet">
</head>
<body class="rpt-body">
<div class="rpt">
	<div class="rpt-bar no-print">
		<button type="button" class="btn btn-p" onclick="window.print()">Cetak Panduan</button>
	</div>

	<header class="kop">
		<span class="logo"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V10l5 3V10l5 3V6h4v15"/></svg></span>
		<div>
			<h1>Panduan Penilaian Kinerja Karyawan</h1>
			<p>Pabrik Plastik "Sukses Mandiri" &middot; Acuan pengisian skor penilaian di lapangan</p>
		</div>
	</header>

	<p class="muted" style="line-height:1.7;margin-bottom:22px">
		Dokumen ini berisi kriteria, tingkat (sub-kriteria), dan indikator/keterangan untuk tiap skor penilaian.
		Cocokkan kondisi nyata karyawan di lapangan dengan indikator yang paling sesuai, lalu catat skornya (1-5) untuk
		dimasukkan ke sistem pada menu Perangkingan.
	</p>

	<?php if(count($kriteria) == 0){ ?>
		<p class="empty">Belum ada kriteria yang ditetapkan.</p>
	<?php } ?>

	<?php foreach($kriteria as $k){
		$sub->execute(array($k['id_kriteria']));
		$list = $sub->fetchAll(PDO::FETCH_ASSOC);
		$bobotPersen = $totalBobot > 0 ? round(((float)$k['bobot_kriteria'] / $totalBobot) * 100) : 0;
	?>
	<h2><?php echo lh($k['nama_kriteria']) ?> <span class="muted" style="font-weight:400;font-size:14px">(bobot <?php echo $bobotPersen ?>%)</span></h2>
	<div class="tw"><table class="t">
		<thead><tr><th width="60">Skor</th><th width="150">Label</th><th>Indikator / keterangan penilaian</th></tr></thead>
		<tbody>
			<?php if(count($list) == 0){ ?><tr><td colspan="3" class="empty">Belum ada sub kriteria untuk kriteria ini.</td></tr><?php } ?>
			<?php foreach($list as $s){ ?>
			<tr>
				<td class="c"><b><?php echo lh($s['nilai_sub_kriteria'] + 0) ?></b></td>
				<td><?php echo lh($s['nama_sub_kriteria']) ?></td>
				<td><?php echo trim((string)$s['indikator']) != '' ? lh($s['indikator']) : '-' ?></td>
			</tr>
			<?php } ?>
		</tbody>
	</table></div>
	<?php } ?>

	<h2 style="margin-top:30px">Lembar Penilaian</h2>
	<p class="muted" style="margin-bottom:10px">Diisi tangan di lapangan, lalu dimasukkan ke sistem.</p>
	<div class="tw"><table class="t">
		<thead><tr>
			<th>Nama Karyawan</th>
			<?php foreach($kriteria as $k){ ?><th class="c"><?php echo lh($k['nama_kriteria']) ?></th><?php } ?>
			<th width="160">Catatan</th>
		</tr></thead>
		<tbody>
			<?php for($i = 0; $i < 8; $i++){ ?>
			<tr style="height:34px">
				<td>&nbsp;</td>
				<?php foreach($kriteria as $k){ ?><td class="c">&nbsp;</td><?php } ?>
				<td>&nbsp;</td>
			</tr>
			<?php } ?>
		</tbody>
	</table></div>

	<div class="ttd">
		Purwokerto, ______________________<br>
		Dinilai oleh,
		<div class="gap"></div>
		<b>____________________________</b><br>Penilai / Supervisor
	</div>
</div>
</body>
</html>
