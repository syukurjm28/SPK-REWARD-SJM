<?php
include "header.php";
$page = isset($_GET['page']) ? $_GET['page'] : "";

if($page == 'hapus'){
	if(isset($_GET['id'])){
		$stmt = $db->prepare("delete from topsis_kriteria where id_kriteria=?");
		$stmt->execute(array((int)$_GET['id']));
	}
	?><script>location.href='kriteria.php'</script><?php
} else if($page == 'form'){
	$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
	$lama = 0; $nama = ''; $bobot = '';
	if($id){
		$s = $db->prepare("select * from topsis_kriteria where id_kriteria=?");
		$s->execute(array($id));
		$r = $s->fetch(PDO::FETCH_ASSOC);
		if($r){ $nama = $r['nama_kriteria']; $lama = (float)$r['bobot_kriteria']; $bobot = round($lama * 100, 2); } else { $id = 0; }
	}
	$total = (float)$db->query("select coalesce(sum(bobot_kriteria),0) from topsis_kriteria")->fetchColumn();
	$lain = $total - $lama;
	$err = ''; $done = false;

	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$nama = trim($_POST['nama']);
		$bobot = (float)str_replace(',', '.', $_POST['bobot']);
		if($nama === ''){
			$err = 'Nama kriteria wajib diisi.';
		} else if($bobot <= 0 || $bobot > 100){
			$err = 'Bobot harus lebih dari 0 dan maksimal 100.';
		} else if(round($lain + $bobot / 100, 4) > 1){
			$err = 'Total bobot semua kriteria tidak boleh melebihi 100%. Sisa bobot yang tersedia: '.round((1 - $lain) * 100, 2).'%.';
		} else {
			$b = $bobot / 100;
			if($id){
				$st = $db->prepare("update topsis_kriteria set nama_kriteria=?, bobot_kriteria=? where id_kriteria=?");
				$ok = $st->execute(array($nama, $b, $id));
			} else {
				$st = $db->prepare("insert into topsis_kriteria (nama_kriteria,bobot_kriteria) values(?,?)");
				$ok = $st->execute(array($nama, $b));
			}
			if($ok){ $done = true; } else { $err = 'Gagal menyimpan data.'; }
		}
	}
	spk_head('krit', $id ? 'Edit Kriteria' : 'Tambah Kriteria', 'Sisa bobot yang bisa dipakai: '.round((1 - $lain) * 100, 2).'%', spk_btn('kriteria.php', 'Kembali', 'back'));
	if($done){ ?><script>location.href='kriteria.php'</script><?php }
	?>
	<form method="post" class="fcard">
		<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
		<div class="fg">
			<div class="fld full">
				<label for="nama">Nama kriteria</label>
				<input type="text" id="nama" name="nama" placeholder="Contoh: Kehadiran" value="<?php echo h($nama) ?>" required autofocus>
			</div>
			<div class="fld">
				<label for="bobot">Bobot</label>
				<div class="suf"><input type="text" id="bobot" name="bobot" inputmode="decimal" placeholder="25" value="<?php echo h($bobot) ?>" required><span>%</span></div>
				<small>Total seluruh kriteria sebaiknya tepat 100%.</small>
			</div>
		</div>
		<div class="fa">
			<button type="submit" name="<?php echo $id ? 'update' : 'simpan' ?>" class="btn btn-p"><?php echo $id ? 'Simpan Perubahan' : 'Simpan' ?></button>
			<a href="kriteria.php" class="btn">Batal</a>
		</div>
	</form>
<?php
} else {
	$rows = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$sum = 0; foreach($rows as $r){ $sum += (float)$r['bobot_kriteria']; }
	$pct = round($sum * 100, 2);
	spk_head('krit', 'Data Kriteria', 'Faktor penilaian karyawan beserta bobotnya.', spk_btn('?page=form', 'Tambah Kriteria', 'plus', 'btn-p'));
	if(count($rows) > 0){
		if(round($sum, 4) == 1){ ?><div class="alert al-g">Total bobot <b>100%</b>. Bobot sudah lengkap.</div>
		<?php } else { ?><div class="alert al-y">Total bobot saat ini <b><?php echo $pct ?>%</b>. Idealnya tepat 100% agar penilaian seimbang.</div><?php }
	}
	?>
	<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th width="60">No</th><th>Kriteria</th><th>Bobot</th><th class="r" width="110">Aksi</th></tr></thead>
		<tbody>
		<?php if(count($rows) == 0){ ?><tr><td colspan="4" class="empty">Belum ada kriteria. Klik <b>Tambah Kriteria</b> untuk memulai.</td></tr><?php } ?>
		<?php $no = 1; foreach($rows as $r){ $p = round((float)$r['bobot_kriteria'] * 100, 2); ?>
		<tr>
			<td><?php echo $no++ ?></td>
			<td><b><?php echo h($r['nama_kriteria']) ?></b></td>
			<td><div class="wm"><span class="trk"><span class="bar" style="width:<?php echo min(100, $p) ?>%"></span></span><b><?php echo $p ?>%</b></div></td>
			<td class="r"><span class="acts">
				<?php echo spk_icbtn('?page=form&id='.(int)$r['id_kriteria'], 'Edit', 'edit', 'btn-w'); ?>
				<?php echo spk_icbtn('?page=hapus&id='.(int)$r['id_kriteria'], 'Hapus', 'trash', 'btn-r', 'Hapus kriteria ini?'); ?>
			</span></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>
<?php
}
include "footer.php";
?>
