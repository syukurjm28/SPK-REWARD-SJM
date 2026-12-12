<?php
include "header.php";
include_once "topsis.php";
include_once "saw.php";
include_once "ai.php";

$err = ''; $hasilBaru = null;

if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['buat'])){
	if(!$spk_admin){
		$err = 'Hanya Admin yang dapat membuat analisis baru.';
	} else {
		$t = hitungTopsis($db);
		if($t['data']){
			$s = null;
			try { $s = hitungSAW($db); } catch (Exception $e) { $s = null; }
			$hasilBaru = ai_buatInsight($db, $t, $s);
		} else {
			$err = 'Belum ada data penilaian yang lengkap untuk dianalisis.';
		}
	}
}

$terakhir = ai_insightTerakhir($db);
$riwayat  = ai_riwayatInsight($db, 8);

spk_head('ai', 'Analisis AI', 'Narasi analisis hasil perangkingan yang dibuat otomatis oleh Generative AI.',
	spk_btn('perbandingan.php', 'Perbandingan Metode', 'rank').' '.spk_btn('index.php', 'Kembali', 'back'));

if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php }
if($hasilBaru !== null){
	if($hasilBaru['sumber'] === 'ai'){ ?><div class="alert al-g">Analisis baru berhasil dibuat oleh Generative AI (<?php echo h(AI_PROVIDER) ?>).</div><?php }
	else { ?><div class="alert al-y">Analisis dibuat memakai <b>narasi template</b> (bukan AI), karena <?php echo AI_API_KEY === '' ? 'API key belum dikonfigurasi di <code>config.php</code>.' : 'pemanggilan API gagal: '.h($hasilBaru['error']); ?></div><?php }
}
?>

<div class="panel">
	<h4>Buat analisis terbaru</h4>
	<p class="muted" style="margin-bottom:16px">
		Menghitung ulang TOPSIS &amp; SAW dari data penilaian saat ini, lalu meminta Generative AI merangkum hasilnya
		menjadi narasi singkat untuk Pimpinan. Jika API key belum diisi, sistem otomatis memakai narasi berbasis template
		(tanpa perlu internet maupun biaya API).
	</p>
	<?php if($spk_admin){ ?>
	<form method="post">
		<button type="submit" name="buat" value="1" class="btn btn-p">Buat Analisis Baru</button>
	</form>
	<?php } else { ?>
	<p class="muted">Hanya Admin yang dapat membuat analisis baru. Hubungi admin bila ingin memperbarui analisis ini.</p>
	<?php } ?>
</div>

<div class="panel">
	<h4>Analisis terakhir</h4>
	<?php if(!$terakhir){ ?>
		<div class="empty">Belum ada analisis yang dibuat.</div>
	<?php } else { ?>
		<p style="line-height:1.7"><?php echo nl2br(h($terakhir['konten'])) ?></p>
		<p class="muted" style="margin-top:10px">
			Sumber: <b><?php echo $terakhir['sumber'] === 'ai' ? 'Generative AI' : 'Template otomatis' ?></b>
			&middot; Dibuat <?php echo date('d-m-Y H:i', strtotime($terakhir['dibuat_pada'])) ?>
		</p>
	<?php } ?>
</div>

<?php if(count($riwayat) > 1){ ?>
<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th width="160">Tanggal</th><th>Sumber</th><th>Ringkasan</th></tr></thead>
		<tbody>
		<?php foreach(array_slice($riwayat, 1) as $r){ ?>
		<tr>
			<td><?php echo date('d-m-Y H:i', strtotime($r['dibuat_pada'])) ?></td>
			<td><span class="badge <?php echo $r['sumber'] === 'ai' ? 'b-top' : 'b-none' ?>"><?php echo $r['sumber'] === 'ai' ? 'AI' : 'Template' ?></span></td>
			<td class="muted"><?php echo h(mb_substr($r['konten'], 0, 140)) ?>&hellip;</td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
</div></div>
<?php } ?>

<?php include "footer.php"; ?>
