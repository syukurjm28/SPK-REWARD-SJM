<?php
include "header.php";
include_once "topsis.php";
include_once "ai.php";

// Pertahanan berlapis: meski header.php sudah menjaga lewat whitelist $spk_karyawan_allowed,
// halaman ini sengaja mengecek ulang secara eksplisit karena berisi data personal sensitif.
if(!$spk_karyawan || $spk_id_alt <= 0){
	spk_head('user', 'Hasil Saya', '', '');
	?><div class="alert al-r">
		Akun Anda belum terhubung ke data karyawan manapun. Silakan hubungi Admin untuk menghubungkan akun ini ke data
		karyawan yang sesuai.
	</div><?php
	include "footer.php";
	exit;
}

$err = ''; $infoAI = null;
$analisis = ai_analisisPersonal($db, $spk_id_alt);
// Penjelasan personal hanya bermakna bila skor lengkap DAN peringkat resmi sudah diproses Admin.
$bisaBuat = ($analisis['lengkap'] && $analisis['diproses']);
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['buat'])){
	if(!$bisaBuat){
		$err = 'Penjelasan baru dapat dibuat setelah skor Anda lengkap dan peringkat resmi diproses oleh Admin.';
	} else if(ai_sisaJatahPersonal($db, $spk_id_alt) <= 0){
		$err = 'Batas pembuatan penjelasan hari ini ('.(int)AI_BATAS_PERSONAL_HARIAN.' kali) sudah tercapai. Silakan coba lagi besok.';
	} else {
		$infoAI = ai_buatInsightPersonal($db, $spk_id_alt);
	}
}

$namaStmt = $db->prepare("select nama_alternatif from topsis_alternatif where id_alternatif=?");
$namaStmt->execute(array($spk_id_alt));
$namaSaya = $namaStmt->fetchColumn();

$insightTerakhir = ai_insightPersonalTerakhir($db, $spk_id_alt);

// Urutkan ulang berdasarkan id_kriteria untuk tabel "Skor Saya" (prioritas yang
// dari ai_analisisPersonal() sudah terurut dari gap terbesar, dipakai di bagian lain)
$berdasarkanId = $analisis['prioritas'];
usort($berdasarkanId, function($a, $b){ return $a['id_kriteria'] <=> $b['id_kriteria']; });

spk_head('user', 'Hasil Saya - ' . $namaSaya, 'Lihat hasil penilaian Anda sendiri dan penjelasan personal tentang apa yang perlu ditingkatkan.', '');
?>

<?php if(!$analisis['lengkap']){ ?>
<div class="panel empty">
	Penilaian Anda untuk periode ini belum lengkap. Silakan hubungi Admin/HR untuk melengkapi data penilaian terlebih dahulu.
</div>
<?php } else {
	$h = $analisis['hasil'];
	// "Top X%" = peringkat / jumlah karyawan dinilai: peringkat 1 dari 10 -> Top 10%, peringkat 10 dari 10 -> Top 100%.
	// (Rumus lama menghasilkan "Top 1%" untuk juara dan "Top 90%" untuk peringkat terakhir.)
	$topPersen = ($analisis['diproses'] && $analisis['total_dinilai'] > 0)
		? max(1, (int)ceil(((int)$h['peringkat'] / $analisis['total_dinilai']) * 100)) : 0;
?>
<?php if($analisis['diproses']){ ?>
<div class="stats">
	<div><b>#<?php echo (int)$h['peringkat'] ?></b><span>Peringkat Anda (dari <?php echo $analisis['total_dinilai'] ?> karyawan)</span></div>
	<div><b><?php echo number_format((float)$h['nilai_preferensi'], 4) ?></b><span>Nilai preferensi V (TOPSIS)</span></div>
	<div><?php echo badgeKet($h['keterangan']); ?><span>Status kelayakan saat ini</span></div>
	<div><b>Top <?php echo $topPersen ?>%</b><span>Posisi Anda secara relatif</span></div>
</div>
<?php } else { ?>
<div class="alert al-y">
	Skor Anda sudah lengkap, tetapi peringkat resmi periode ini <b>belum diproses</b>. Hubungi Admin/HR agar menjalankan
	perangkingan; skor dan prioritas perbaikan Anda tetap bisa dilihat di bawah ini.
</div>
<?php } ?>

<div class="panel">
	<h4>Skor Anda per Kriteria</h4>
	<div class="tw"><table class="t">
		<thead><tr><th>Kriteria</th><th class="c">Bobot</th><th class="c">Skor Anda</th><th>Untuk naik satu level</th></tr></thead>
		<tbody>
		<?php foreach($berdasarkanId as $p){ ?>
		<tr>
			<td><?php echo h($p['nama_kriteria']) ?></td>
			<td class="c"><?php echo number_format($p['bobot'] * 100, 0) ?>%</td>
			<td class="c"><b><?php echo (int)$p['nilai_mentah'] ?>/5</b></td>
			<td class="muted"><?php echo $p['next_indikator'] ? h($p['next_label']) . ': ' . h($p['next_indikator']) : '<span style="font-style:italic">Sudah skor maksimal</span>' ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>

<div class="panel">
	<h4>Prioritas Perbaikan</h4>
	<p class="muted" style="margin-bottom:14px">Kriteria di bawah diurutkan dari yang paling berpengaruh untuk Anda tingkatkan (bobot besar &amp; skor masih ada ruang naik).</p>
	<div class="tw"><table class="t">
		<thead><tr><th width="40">#</th><th>Kriteria</th><th class="c">Skor saat ini</th><th>Langkah untuk naik</th></tr></thead>
		<tbody>
		<?php foreach(array_slice($analisis['prioritas'], 0, 3) as $i => $p){ ?>
		<tr>
			<td><?php echo $i + 1 ?></td>
			<td><?php echo h($p['nama_kriteria']) ?></td>
			<td class="c"><?php echo (int)$p['nilai_mentah'] ?>/5</td>
			<td class="muted"><?php echo $p['next_indikator'] ? h($p['next_indikator']) : 'Sudah maksimal pada kriteria ini.' ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>
<?php } ?>

<div class="panel">
	<h4>Mengapa saya belum/sudah layak? (Penjelasan AI)</h4>
	<p class="muted" style="margin-bottom:14px">
		Penjelasan personal ini dibuat khusus untuk Anda berdasarkan hasil penilaian TOPSIS saat ini - tidak membandingkan
		dengan nama karyawan lain.
	</p>
	<?php if($err != ''){ ?><div class="alert al-r" style="margin-bottom:14px"><?php echo h($err) ?></div><?php } ?>
	<?php if($bisaBuat){ ?>
	<form method="post">
		<button type="submit" name="buat" value="1" class="btn btn-p">Buat Penjelasan Saya</button>
	</form>
	<?php } else { ?>
	<p class="muted">Penjelasan dapat dibuat setelah skor Anda lengkap dan peringkat resmi diproses oleh Admin.</p>
	<?php } ?>
	<?php if($infoAI !== null){ ?>
		<?php if($infoAI['sumber'] === 'ai'){ ?>
		<div class="alert al-g" style="margin-top:14px">Penjelasan baru berhasil dibuat oleh Generative AI.</div>
		<?php } else { ?>
		<div class="alert al-y" style="margin-top:14px">Penjelasan dibuat memakai narasi template (bukan AI) karena API key belum dikonfigurasi atau pemanggilan API gagal.</div>
		<?php } ?>
	<?php } ?>
	<?php if($insightTerakhir){ ?>
	<div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--line)">
		<p style="line-height:1.7"><?php echo nl2br(h($insightTerakhir['konten'])) ?></p>
		<p class="muted" style="margin-top:10px">
			Sumber: <b><?php echo $insightTerakhir['sumber'] === 'ai' ? 'Generative AI' : 'Template otomatis' ?></b>
			&middot; Dibuat <?php echo date('d-m-Y H:i', strtotime($insightTerakhir['dibuat_pada'])) ?>
		</p>
	</div>
	<?php } else { ?>
	<p class="empty" style="margin-top:14px">Belum ada penjelasan yang dibuat.</p>
	<?php } ?>
</div>

<?php include "footer.php"; ?>
