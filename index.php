<?php
include "header.php";
include_once "topsis.php";

$totalKaryawan = (int)$db->query("select count(*) from topsis_alternatif")->fetchColumn();
$totalKriteria = (int)$db->query("select count(*) from topsis_kriteria")->fetchColumn();

// Hasil perangkingan terakhir yang tersimpan (diisi saat Eksekusi Perangkingan)
$hasil = $db->query("select a.nama_alternatif, h.nilai_preferensi as hasil_alternatif, h.keterangan as ket_alternatif
	from topsis_hasil h
	join topsis_alternatif a on a.id_alternatif = h.id_alternatif
	where h.keterangan in ('Sangat Layak','Layak','Dipertimbangkan','Tidak Layak')
	order by h.nilai_preferensi desc")->fetchAll(PDO::FETCH_ASSOC);
$sangatLayak = 0;
foreach($hasil as $h){ if($h['ket_alternatif'] == 'Sangat Layak'){ $sangatLayak++; } }
?>
<?php
spk_head('home', 'Beranda', 'Ringkasan penilaian karyawan penerima reward bonus - Metode TOPSIS',
	$spk_admin ? spk_btn('execute-rangking.php', 'Eksekusi Perangkingan', 'play', 'btn-d') : '');
?>

<div class="stats">
	<div><b><?php echo $totalKaryawan ?></b><span>Karyawan</span></div>
	<div><b><?php echo $totalKriteria ?></b><span>Kriteria penilaian</span></div>
	<div><b><?php echo count($hasil) ?></b><span>Sudah diperingkat</span></div>
	<div><b><?php echo $sangatLayak ?></b><span>Sangat layak menerima bonus</span></div>
</div>

<div class="panel">
	<h4>Peringkat karyawan</h4>
	<p class="muted">Nilai preferensi (V) dari metode TOPSIS, diurutkan dari yang tertinggi.</p>
	<?php if(count($hasil) == 0){ ?>
		<div class="empty">
			Belum ada hasil perangkingan.<br>
			<?php echo $spk_admin ? 'Isi nilai karyawan di menu Perangkingan, lalu klik Eksekusi Perangkingan.' : 'Hubungi admin untuk menjalankan perangkingan.'; ?>
		</div>
	<?php } else { ?>
	<ol class="rank">
		<?php $no = 1; foreach($hasil as $h){ $v = (float)$h['hasil_alternatif']; ?>
		<li>
			<span class="rn"><?php echo $no++ ?></span>
			<span class="nm" title="<?php echo htmlspecialchars($h['nama_alternatif']) ?>"><?php echo htmlspecialchars($h['nama_alternatif']) ?></span>
			<span class="trk"><span class="bar <?php echo classKet($h['ket_alternatif']) ?>" style="width:<?php echo max(2, round($v * 100)) ?>%"></span></span>
			<span class="v"><?php echo number_format($v, 4) ?></span>
		</li>
		<?php } ?>
	</ol>
	<div class="legend">
		<span><i style="background:var(--teal)"></i>Sangat Layak (V &ge; 0,75)</span>
		<span><i style="background:var(--blue)"></i>Layak (V &ge; 0,50)</span>
		<span><i style="background:var(--amber)"></i>Dipertimbangkan (V &ge; 0,25)</span>
		<span><i style="background:var(--red)"></i>Tidak Layak</span>
	</div>
	<?php } ?>
</div>
<?php
include "footer.php";
?>
