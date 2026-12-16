<?php
include "header.php";
include_once "topsis.php";

// Ambil hasil terakhir dari kedua metode (sudah dihitung bersamaan oleh execute-rangking.php)
$rows = $db->query("
	select a.id_alternatif, a.nama_alternatif,
	       t.peringkat as rank_topsis, t.nilai_preferensi as v_topsis, t.keterangan as ket_topsis,
	       s.peringkat as rank_saw,    s.nilai_utility as v_saw,       s.keterangan as ket_saw
	from topsis_alternatif a
	left join topsis_hasil t on t.id_alternatif = a.id_alternatif
	left join saw_hasil   s on s.id_alternatif = a.id_alternatif
	order by (t.peringkat is null or t.peringkat = 0), t.peringkat
")->fetchAll(PDO::FETCH_ASSOC);

// Korelasi peringkat Spearman antara TOPSIS & SAW, sebagai indikator konsistensi kedua metode
$rankTopsisMap = array(); $rankSawMap = array();
foreach($rows as $r){
	if((int)$r['rank_topsis'] > 0){ $rankTopsisMap[$r['id_alternatif']] = (int)$r['rank_topsis']; }
	if((int)$r['rank_saw'] > 0){ $rankSawMap[$r['id_alternatif']] = (int)$r['rank_saw']; }
}
$rho = spearmanRho($rankTopsisMap, $rankSawMap);
$n = count(array_intersect_key($rankTopsisMap, $rankSawMap));
$sepakatTop3 = 0;
foreach($rows as $r){
	if((int)$r['rank_topsis'] > 0 && (int)$r['rank_topsis'] <= 3 && (int)$r['rank_saw'] > 0 && (int)$r['rank_saw'] <= 3){ $sepakatTop3++; }
}

spk_head('rank', 'Perbandingan Metode', 'TOPSIS (utama) dibandingkan dengan SAW (pembanding) dari data penilaian yang sama.',
	// "Hitung Ulang" & perangkingan.php hanya untuk Admin; untuk Pimpinan tombolnya hanya memantul ke Beranda.
	($spk_admin ? spk_btn('execute-rangking.php', 'Hitung Ulang', 'play', 'btn-d').' ' : '').spk_btn($spk_admin ? 'perangkingan.php' : $spk_home, 'Kembali', 'back'));

if(count($rows) == 0 || $rho === null){
	?><div class="panel empty">Belum ada hasil untuk dibandingkan. <?php echo $spk_admin ? 'Jalankan <b>Eksekusi Perangkingan</b> terlebih dahulu di menu Perangkingan.' : 'Hubungi Admin untuk menjalankan Eksekusi Perangkingan terlebih dahulu.' ?></div><?php
} else {
	$label = $rho >= 0.9 ? 'Sangat konsisten' : ($rho >= 0.7 ? 'Konsisten' : ($rho >= 0.4 ? 'Cukup konsisten' : 'Kurang konsisten'));
	$kelasBadge = $rho >= 0.7 ? 'b-top' : ($rho >= 0.4 ? 'b-mid' : 'b-low');
	?>
	<div class="stats">
		<div><b><?php echo number_format($rho, 3) ?></b><span>Korelasi peringkat Spearman (TOPSIS vs SAW)</span></div>
		<div><b><?php echo $sepakatTop3 ?>/3</b><span>Kesepakatan top-3 kedua metode</span></div>
		<div><b><?php echo $n ?></b><span>Karyawan dibandingkan (nilai lengkap)</span></div>
		<div><span class="badge <?php echo $kelasBadge ?>" style="font-size:13px;padding:6px 14px"><?php echo $label ?></span></div>
	</div>
	<div class="panel">
		<h4>Grafik Nilai Preferensi</h4>
		<p class="muted" style="margin-bottom:14px">Nilai V dari TOPSIS dan nilai utility dari SAW untuk tiap karyawan (skala sama, 0-1).</p>
		<canvas id="chartBanding" height="110"></canvas>
	</div>

	<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr>
			<th>Karyawan</th>
			<th class="c">Peringkat TOPSIS</th><th class="r">Nilai V (TOPSIS)</th><th>Keputusan TOPSIS</th>
			<th class="c">Peringkat SAW</th><th class="r">Nilai Utility (SAW)</th><th>Keputusan SAW</th>
			<th class="c">Selisih peringkat</th>
		</tr></thead>
		<tbody>
		<?php foreach($rows as $r){
			$rt = (int)$r['rank_topsis']; $rs = (int)$r['rank_saw'];
			$ada = $rt > 0 && $rs > 0;
			$selisih = $ada ? abs($rt - $rs) : null; ?>
		<tr data-row>
			<td><span class="nm"><?php echo spk_av($r['nama_alternatif']) ?><?php echo h($r['nama_alternatif']) ?></span></td>
			<td class="c"><?php echo $rt > 0 ? $rt : '-' ?></td>
			<td class="r"><?php echo $rt > 0 ? number_format($r['v_topsis'], 4) : '-' ?></td>
			<td><?php echo $rt > 0 ? badgeKet($r['ket_topsis']) : badgeKet('') ?></td>
			<td class="c"><?php echo $rs > 0 ? $rs : '-' ?></td>
			<td class="r"><?php echo $rs > 0 ? number_format($r['v_saw'], 4) : '-' ?></td>
			<td><?php echo $rs > 0 ? badgeKet($r['ket_saw']) : badgeKet('') ?></td>
			<td class="c"><?php echo $ada ? ($selisih == 0 ? '<span class="badge b-top">Sama</span>' : $selisih.' posisi') : '-' ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>
	<p class="muted" style="margin:12px 0 0">
		Korelasi Spearman mendekati 1 berarti kedua metode sangat sepakat; mendekati 0 atau negatif berarti rekomendasi kedua
		metode berbeda jauh dan bobot/skala kriteria sebaiknya ditinjau ulang.
	</p>

	<script src="js/Chart.min.js"></script>
	<script>
	(function(){
		var labels = <?php echo json_encode(array_map(function($r){ return $r['nama_alternatif']; }, $rows)); ?>;
		var vTopsis = <?php echo json_encode(array_map(function($r){ return $r['v_topsis'] !== null ? round((float)$r['v_topsis'], 4) : null; }, $rows)); ?>;
		var vSaw    = <?php echo json_encode(array_map(function($r){ return $r['v_saw'] !== null ? round((float)$r['v_saw'], 4) : null; }, $rows)); ?>;
		var ctx = document.getElementById('chartBanding').getContext('2d');
		new Chart(ctx, {
			type: 'bar',
			data: {
				labels: labels,
				datasets: [
					{ label: 'TOPSIS (Nilai V)', data: vTopsis, backgroundColor: '#2f7fc1' },
					{ label: 'SAW (Nilai Utility)', data: vSaw, backgroundColor: '#0f9d84' }
				]
			},
			options: {
				responsive: true,
				scales: { yAxes: [{ ticks: { beginAtZero: true, max: 1 } }] }
			}
		});
	})();
	</script>
<?php
}
include "footer.php";
?>
