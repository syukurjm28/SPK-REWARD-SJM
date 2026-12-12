<?php
include "header.php";
include_once "topsis.php";
include_once "saw.php";
$t = hitungTopsis($db);      // metode utama
$s = hitungSAW($db);         // INOVASI: dihitung sekaligus agar selalu sinkron untuk perbandingan
$kriteria = $t['kriteria'];
$data = $t['data'];

function spk_matrix($kriteria, $data, $key, $dec){
	echo '<div class="tw"><table class="t"><thead><tr><th width="60">No</th><th>Karyawan</th>';
	foreach($kriteria as $k){ echo '<th class="r">'.h($k['nama_kriteria']).'</th>'; }
	echo '</tr></thead><tbody>';
	$no = 1;
	foreach($data as $d){
		echo '<tr><td>'.$no++.'</td><td>'.h($d['nama']).'</td>';
		foreach($kriteria as $k){
			$v = $d[$key][$k['id_kriteria']];
			echo '<td class="r">'.($dec === null ? h($v + 0) : number_format($v, $dec)).'</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

spk_head('rank', 'Hasil Perangkingan', 'Perhitungan metode TOPSIS dari data penilaian terbaru.',
	spk_btn('perbandingan.php', 'Lihat Perbandingan dengan SAW', 'rank').' '.spk_btn('perangkingan.php', 'Kembali', 'back'));

if(count($t['belum']) > 0){
	$nm = array(); foreach($t['belum'] as $b){ $nm[] = h($b['nama_alternatif']); }
	?><div class="alert al-y"><b>Belum dinilai lengkap</b> dan tidak diikutkan: <?php echo implode(', ', $nm) ?>.</div><?php
}

if(count($data) == 0){
	?><div class="panel empty">Belum ada data penilaian. Isi dulu di menu Perangkingan.</div><?php
} else {
	$top = array_slice($data, 0, 3);
	?>
	<div class="pod">
		<?php foreach($top as $d){ ?>
		<div class="pc p<?php echo $d['rank'] ?>">
			<small>Peringkat <?php echo $d['rank'] ?></small>
			<h4><?php echo h($d['nama']) ?></h4>
			<div class="pv"><?php echo number_format($d['v'], 4) ?></div>
			<?php echo badgeKet($d['ket']) ?>
		</div>
		<?php } ?>
	</div>
	<div class="alert al-g" style="margin-bottom:22px">
		Metode SAW (pembanding) juga sudah dihitung ulang dari data yang sama.
		<a href="perbandingan.php"><b>Lihat perbandingan kedua metode &rarr;</b></a>
	</div>

	<div class="tcard" style="margin-bottom:22px"><div class="tw">
	<table class="t">
		<thead><tr><th width="90">Peringkat</th><th>Karyawan</th><th class="r">D+</th><th class="r">D-</th><th width="220">Nilai V</th><th>Keputusan</th></tr></thead>
		<tbody>
		<?php foreach($data as $d){ ?>
		<tr>
			<td><span class="rn <?php echo $d['rank'] == 1 ? 'g1' : '' ?>"><?php echo $d['rank'] ?></span></td>
			<td><span class="nm"><?php echo spk_av($d['nama']) ?><?php echo h($d['nama']) ?></span></td>
			<td class="r"><?php echo number_format($d['dplus'], 4) ?></td>
			<td class="r"><?php echo number_format($d['dmin'], 4) ?></td>
			<td><div class="wm" style="min-width:0"><span class="trk"><span class="bar <?php echo classKet($d['ket']) ?>" style="width:<?php echo max(2, round($d['v'] * 100)) ?>%"></span></span><b><?php echo number_format($d['v'], 4) ?></b></div></td>
			<td><?php echo badgeKet($d['ket']) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>
	<p class="muted" style="margin-bottom:26px">Batas keputusan: V &ge; 0,75 Sangat Layak; V &ge; 0,50 Layak; V &ge; 0,25 Dipertimbangkan; selain itu Tidak Layak.</p>

	<h2 style="font-size:16px;margin-bottom:12px">Detail perhitungan</h2>
	<details class="dt">
		<summary>1. Matriks Keputusan (X)</summary>
		<div class="note">Bobot:
			<?php foreach($kriteria as $k){ echo h($k['nama_kriteria']).' = '.h($k['bobot_kriteria']).' &nbsp; '; } ?>
		</div>
		<?php spk_matrix($kriteria, $data, 'x', null); ?>
	</details>
	<details class="dt"><summary>2. Matriks Ternormalisasi (R)</summary><?php spk_matrix($kriteria, $data, 'r', 4); ?></details>
	<details class="dt"><summary>3. Matriks Ternormalisasi Terbobot (Y)</summary><?php spk_matrix($kriteria, $data, 'y', 4); ?></details>
	<details class="dt">
		<summary>4. Solusi Ideal Positif (A+) dan Negatif (A-)</summary>
		<div class="tw"><table class="t">
			<thead><tr><th>Solusi ideal</th><?php foreach($kriteria as $k){ ?><th class="r"><?php echo h($k['nama_kriteria']) ?></th><?php } ?></tr></thead>
			<tbody>
				<tr><td>A+ (nilai maksimum)</td><?php foreach($kriteria as $k){ ?><td class="r"><?php echo number_format($t['aplus'][$k['id_kriteria']], 4) ?></td><?php } ?></tr>
				<tr><td>A- (nilai minimum)</td><?php foreach($kriteria as $k){ ?><td class="r"><?php echo number_format($t['amin'][$k['id_kriteria']], 4) ?></td><?php } ?></tr>
			</tbody>
		</table></div>
	</details>
<?php
}
include "footer.php";
?>
