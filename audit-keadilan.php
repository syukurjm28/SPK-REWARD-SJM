<?php
include "header.php";
include_once "fairness.php";

$jmlAtribut = jumlahAtributTerisi($db);
$diJk = hitungDisparateImpact($db, 'jenis_kelamin');
$diShift = hitungDisparateImpact($db, 'shift');
$korelasi = hitungKorelasiMasaKerja($db);

function spk_labelAtribut($kolom, $g){
	if($kolom == 'jenis_kelamin'){ return $g == 'L' ? 'Laki-laki' : ($g == 'P' ? 'Perempuan' : $g); }
	return $g;
}
function spk_biasBadge($ratio, $bias){
	if($ratio === null){ return '<span class="badge b-none">-</span>'; }
	if($bias){ return '<span class="badge b-low">'.number_format($ratio, 2).' - berpotensi bias</span>'; }
	return '<span class="badge b-top">'.number_format($ratio, 2).' - aman</span>';
}

spk_head('ai', 'Audit Keadilan', 'Menguji apakah hasil keputusan TOPSIS berkorelasi mencurigakan dengan atribut yang bukan kriteria resmi.',
	($spk_admin ? spk_btn('alternatif.php', 'Kelola Atribut Karyawan', 'user').' ' : '').spk_btn('perbandingan.php', 'Kembali', 'back'));

?>
<div class="alert al-y" style="line-height:1.7">
	<b>Catatan penting:</b> jenis kelamin, masa kerja, dan shift <b>bukan kriteria penilaian</b> dan
	<b>tidak pernah dipakai</b> dalam perhitungan TOPSIS/SAW - lihat <code>topsis.php</code>/<code>saw.php</code>
	yang hanya membaca tabel <code>topsis_penilaian</code>. Alat ini semata menguji apakah hasil akhirnya KEBETULAN
	berkorelasi dengan atribut tersebut. Hasil di sini <b>bukan bukti hukum</b> ada/tidaknya diskriminasi - anggap
	sebagai alat bantu audit awal yang perlu ditinjau lebih lanjut oleh HR, apalagi dengan jumlah sampel yang kecil.
</div>

<?php if($jmlAtribut == 0){ ?>
<div class="panel empty">
	Belum ada data atribut (jenis kelamin/masa kerja/shift) yang diisi.
	<?php if($spk_admin){ ?>Isi dulu lewat menu <a href="alternatif.php">Karyawan</a> (bagian "Atribut untuk Audit Keadilan", bersifat opsional).
	<?php } else { ?>Hubungi Admin untuk mengisinya lewat menu Karyawan (bersifat opsional).<?php } ?>
</div>
<?php } else { ?>

<div class="panel">
	<h4>1. Disparate Impact Ratio ("aturan empat-perlima") - Jenis Kelamin</h4>
	<p class="muted" style="margin-bottom:14px">
		Membandingkan proporsi karyawan yang mendapat kategori Sangat Layak/Layak antar kelompok. Standar umum
		(diadaptasi dari aturan EEOC AS): rasio di bawah 0,8 terhadap kelompok dengan tingkat kelulusan tertinggi
		dianggap berpotensi menunjukkan dampak tidak setara (adverse impact).
	</p>
	<?php if(!$diJk['cukup_data']){ ?>
		<p class="empty">Data jenis kelamin belum terisi untuk minimal 2 kelompok berbeda.</p>
	<?php } else { ?>
	<div class="tw"><table class="t">
		<thead><tr><th>Kelompok</th><th class="c">Jumlah dinilai</th><th class="c">Sangat Layak/Layak</th><th class="c">Tingkat lolos</th><th class="c">Rasio vs tertinggi</th></tr></thead>
		<tbody>
		<?php foreach($diJk['hasil'] as $g => $h){ ?>
		<tr>
			<td><?php echo h(spk_labelAtribut('jenis_kelamin', $g)) ?></td>
			<td class="c"><?php echo $h['total'] ?></td>
			<td class="c"><?php echo $h['positif'] ?></td>
			<td class="c"><?php echo number_format($h['rate'] * 100, 1) ?>%</td>
			<td class="c"><?php echo spk_biasBadge($h['ratio_terhadap_tertinggi'], $h['berpotensi_bias']) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
	<?php } ?>
</div>

<div class="panel">
	<h4>2. Disparate Impact Ratio - Shift Kerja</h4>
	<?php if(!$diShift['cukup_data']){ ?>
		<p class="empty">Data shift belum terisi untuk minimal 2 kelompok berbeda.</p>
	<?php } else { ?>
	<div class="tw"><table class="t">
		<thead><tr><th>Kelompok</th><th class="c">Jumlah dinilai</th><th class="c">Sangat Layak/Layak</th><th class="c">Tingkat lolos</th><th class="c">Rasio vs tertinggi</th></tr></thead>
		<tbody>
		<?php foreach($diShift['hasil'] as $g => $h){ ?>
		<tr>
			<td><?php echo h(spk_labelAtribut('shift', $g)) ?></td>
			<td class="c"><?php echo $h['total'] ?></td>
			<td class="c"><?php echo $h['positif'] ?></td>
			<td class="c"><?php echo number_format($h['rate'] * 100, 1) ?>%</td>
			<td class="c"><?php echo spk_biasBadge($h['ratio_terhadap_tertinggi'], $h['berpotensi_bias']) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
	<?php } ?>
</div>

<div class="panel">
	<h4>3. Korelasi Masa Kerja dengan Hasil Akhir</h4>
	<?php if($korelasi['korelasi_dengan_hasil'] === null){ ?>
		<p class="empty">Data masa kerja belum cukup (minimal 3 karyawan) untuk dihitung korelasinya.</p>
	<?php } else { ?>
	<p style="line-height:1.7">
		Korelasi Pearson antara masa kerja dan nilai preferensi V hasil TOPSIS:
		<b><?php echo number_format($korelasi['korelasi_dengan_hasil'], 3) ?></b>
		(<?php echo h(labelKorelasi($korelasi['korelasi_dengan_hasil'])) ?>), dari <?php echo $korelasi['n'] ?> data.
		Korelasi yang kuat menandakan hasil keputusan mungkin lebih dipengaruhi senioritas daripada kriteria kinerja
		yang resmi dipakai.
	</p>
	<?php } ?>
</div>

<div class="panel">
	<h4>4. Uji Proxy: Korelasi Masa Kerja dengan Tiap Kriteria</h4>
	<p class="muted" style="margin-bottom:14px">
		Kriteria yang nilainya ikut berkorelasi kuat dengan masa kerja berpotensi diam-diam menjadi "wakil"
		(proxy) dari senioritas, bukan murni mengukur kinerja saat ini.
	</p>
	<div class="tw"><table class="t">
		<thead><tr><th>Kriteria</th><th class="c">n</th><th class="c">Korelasi dengan masa kerja</th><th>Catatan</th></tr></thead>
		<tbody>
		<?php foreach($korelasi['per_kriteria'] as $pk){
			$r = $pk['korelasi'];
			$kelas = $r === null ? 'b-none' : (abs($r) >= 0.6 ? 'b-low' : (abs($r) >= 0.3 ? 'b-mid' : 'b-top')); ?>
		<tr>
			<td><?php echo h($pk['nama_kriteria']) ?></td>
			<td class="c"><?php echo $pk['n'] ?></td>
			<td class="c"><span class="badge <?php echo $kelas ?>"><?php echo $r === null ? '-' : number_format($r, 3) ?></span></td>
			<td class="muted"><?php echo h(labelKorelasi($r)) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>
<?php } ?>

<?php include "footer.php"; ?>
