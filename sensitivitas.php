<?php
include "header.php";
include_once "topsis.php";

$delta = isset($_GET['delta']) ? (float)$_GET['delta'] : 20;
if($delta <= 0 || $delta > 90){ $delta = 20; }

$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
$m = ambilMatriksPenilaian($db, $kriteria, $altRows);

spk_head('rank', 'Analisis Sensitivitas', 'Menguji seberapa tahan hasil perangkingan TOPSIS terhadap perubahan bobot kriteria.',
	spk_btn('pembobotan.php', 'Pembobotan Kriteria', 'ai').' '.spk_btn('perbandingan.php', 'Kembali', 'back'));

if(count($m['alt']) < 2 || count($kriteria) == 0){
	?><div class="panel empty">Butuh minimal 2 kriteria dan 2 karyawan dengan penilaian lengkap untuk analisis sensitivitas.</div><?php
} else {
	$bobotAsli = array();
	foreach($kriteria as $k){ $bobotAsli[$k['id_kriteria']] = (float)$k['bobot_kriteria']; }

	$baseline = hitungTopsisData($kriteria, $bobotAsli, $m['X'], $m['alt']);
	$rankBaseline = array(); $top1Asli = null;
	foreach($baseline['data'] as $d){
		$rankBaseline[$d['id']] = $d['rank'];
		if($d['rank'] == 1){ $top1Asli = $d['nama']; }
	}

	// Untuk tiap kriteria: simulasikan bobotnya dinaikkan dan diturunkan sebesar $delta%,
	// kriteria lain dibiarkan tetap (penormalan total bobot sudah ditangani di hitungTopsisData),
	// lalu bandingkan peringkat barunya dengan peringkat asli (baseline) di atas.
	$skenario = array();
	foreach($kriteria as $k){
		$idk = $k['id_kriteria'];
		foreach(array(1 + $delta/100, 1 - $delta/100) as $faktor){
			if($faktor <= 0){ continue; }
			$bobotBaru = $bobotAsli;
			$bobotBaru[$idk] = $bobotAsli[$idk] * $faktor;
			$hasil = hitungTopsisData($kriteria, $bobotBaru, $m['X'], $m['alt']);
			$rankBaru = array(); $top1Baru = null;
			foreach($hasil['data'] as $d){
				$rankBaru[$d['id']] = $d['rank'];
				if($d['rank'] == 1){ $top1Baru = $d['nama']; }
			}
			$rho = spearmanRho($rankBaseline, $rankBaru);
			$skenario[] = array(
				'kriteria' => $k['nama_kriteria'],
				'arah' => $faktor > 1 ? 'naik' : 'turun',
				'rho' => $rho,
				'top1_sama' => ($top1Baru === $top1Asli)
			);
		}
	}

	// Kriteria paling sensitif = rata-rata korelasi paling rendah ketika bobotnya diubah
	$rataPerKriteria = array();
	foreach($skenario as $s){
		if(!isset($rataPerKriteria[$s['kriteria']])){ $rataPerKriteria[$s['kriteria']] = array(); }
		$rataPerKriteria[$s['kriteria']][] = $s['rho'];
	}
	$palingSensitif = null; $rhoTerendah = 2;
	foreach($rataPerKriteria as $nama => $list){
		$rata = array_sum($list) / count($list);
		if($rata < $rhoTerendah){ $rhoTerendah = $rata; $palingSensitif = $nama; }
	}
	?>
	<form method="get" style="margin-bottom:18px">
		<label style="font-weight:600;margin-right:10px">Besar perubahan bobot yang diuji:</label>
		<select name="delta" onchange="this.form.submit()" style="padding:8px 12px;border-radius:8px;border:1px solid #d7dde5">
			<?php foreach(array(10,20,30,50) as $d){ ?>
			<option value="<?php echo $d ?>" <?php echo $d == $delta ? 'selected' : '' ?>>&plusmn; <?php echo $d ?>%</option>
			<?php } ?>
		</select>
	</form>

	<div class="stats">
		<div><b><?php echo h($top1Asli) ?></b><span>Peringkat 1 saat ini (bobot asli)</span></div>
		<div><b><?php echo h($palingSensitif) ?></b><span>Kriteria paling sensitif (hasil paling mudah berubah)</span></div>
		<div><b><?php echo count($skenario) ?></b><span>Skenario perubahan bobot diuji</span></div>
	</div>

	<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th>Kriteria diubah</th><th>Arah</th><th class="r">Korelasi dgn hasil asli</th><th>Peringkat-1 tetap sama?</th></tr></thead>
		<tbody>
		<?php foreach($skenario as $s){
			$kelas = $s['rho'] >= 0.9 ? 'b-top' : ($s['rho'] >= 0.7 ? 'b-mid' : 'b-low'); ?>
		<tr>
			<td><?php echo h($s['kriteria']) ?></td>
			<td><?php echo $s['arah'] == 'naik' ? "&uarr; +$delta%" : "&darr; -$delta%" ?></td>
			<td class="r"><span class="badge <?php echo $kelas ?>"><?php echo number_format($s['rho'], 3) ?></span></td>
			<td><?php echo $s['top1_sama'] ? '<span class="badge b-top">Tetap sama</span>' : '<span class="badge b-low">Berubah</span>' ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>
	<p class="muted" style="margin-top:14px;line-height:1.7">
		Korelasi mendekati 1 berarti perubahan bobot pada kriteria tersebut <b>tidak banyak mengubah</b> urutan peringkat
		karyawan - hasil keputusan tahan (robust) terhadap kriteria itu. Korelasi yang jauh dari 1, apalagi bila kolom
		"Peringkat-1" ikut berubah, menandakan hasil SPK ini <b>sensitif</b> terhadap bobot kriteria tersebut, sehingga
		penentuan bobotnya (lihat menu <a href="pembobotan.php">Pembobotan Kriteria</a>) perlu dipertimbangkan hati-hati.
	</p>
<?php
}
include "footer.php";
?>
