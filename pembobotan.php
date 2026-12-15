<?php
include "header.php";
include_once "topsis.php";
include_once "entropy.php";

$err = ''; $info = '';
$alpha = isset($_POST['alpha']) ? (float)$_POST['alpha'] : (isset($_GET['alpha']) ? (float)$_GET['alpha'] : 0.5);
if($alpha < 0 || $alpha > 1){ $alpha = 0.5; }

if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['hitung'])){
	$r = hitungDanSimpanEntropi($db, $alpha);
	if($r['jumlah_data'] < 2){
		$err = 'Butuh minimal 2 karyawan dengan penilaian lengkap agar perhitungan Entropy bermakna.';
	} else {
		$info = 'Bobot Entropy berhasil dihitung dari '.$r['jumlah_data'].' data penilaian karyawan yang lengkap.';
	}
} else if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['terapkan'])){
	if(!$spk_admin){
		$err = 'Hanya Admin yang dapat menerapkan bobot.';
	} else {
		$jml = terapkanBobotGabungan($db);
		$info = "Bobot gabungan berhasil diterapkan ke $jml kriteria. Jalankan Eksekusi Perangkingan untuk melihat dampaknya pada hasil.";
	}
}

$snapshot = bobotEntropiTerakhir($db);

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

<div class="panel">
	<h4>Terapkan ke sistem</h4>
	<p class="muted" style="margin-bottom:14px">
		Bobot kriteria di menu Kriteria akan diganti dengan <b>bobot gabungan</b> di atas. Hasil perangkingan TOPSIS &amp; SAW
		sebelumnya tidak berubah sampai Anda menjalankan <b>Eksekusi Perangkingan</b> lagi.
	</p>
	<?php if($spk_admin){ ?>
	<form method="post" onsubmit="return confirm('Terapkan bobot gabungan ini sebagai bobot resmi kriteria?');">
		<button type="submit" name="terapkan" value="1" class="btn btn-d">Terapkan Bobot Gabungan</button>
	</form>
	<?php } else { ?>
	<p class="muted">Hanya Admin yang dapat menerapkan bobot ini ke sistem.</p>
	<?php } ?>
</div>
<?php } else { ?>
<div class="panel empty">Belum ada perhitungan Entropy. Klik "Hitung Bobot Entropy" di atas.</div>
<?php } ?>

<?php include "footer.php"; ?>
