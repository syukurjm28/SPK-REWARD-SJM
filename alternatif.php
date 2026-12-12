<?php
include "header.php";
include_once "topsis.php";
$page = isset($_GET['page']) ? $_GET['page'] : "";

if($page == 'hapus'){
	if(isset($_GET['id'])){
		$stmt = $db->prepare("delete from topsis_alternatif where id_alternatif=?");
		$stmt->execute(array((int)$_GET['id']));
	}
	?><script>location.href='alternatif.php'</script><?php
} else if($page == 'form'){
	$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
	$nama = '';
	if($id){
		$s = $db->prepare("select * from topsis_alternatif where id_alternatif=?");
		$s->execute(array($id));
		$r = $s->fetch(PDO::FETCH_ASSOC);
		if($r){ $nama = $r['nama_alternatif']; } else { $id = 0; }
	}
	$err = ''; $done = false;
	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$nama = trim($_POST['nama']);
		if($nama === ''){
			$err = 'Nama karyawan wajib diisi.';
		} else {
			if($id){
				$st = $db->prepare("update topsis_alternatif set nama_alternatif=? where id_alternatif=?");
				$ok = $st->execute(array($nama, $id));
			} else {
				$st = $db->prepare("insert into topsis_alternatif(nama_alternatif) values(?)");
				$ok = $st->execute(array($nama));
			}
			if($ok){ $done = true; } else { $err = 'Gagal menyimpan data.'; }
		}
	}
	spk_head('user', $id ? 'Edit Karyawan' : 'Tambah Karyawan', 'Data karyawan yang akan dinilai.', spk_btn('alternatif.php', 'Kembali', 'back'));
	if($done){ ?><script>location.href='alternatif.php'</script><?php }
	?>
	<form method="post" class="fcard">
		<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
		<div class="fg">
			<div class="fld full">
				<label for="nama">Nama karyawan</label>
				<input type="text" id="nama" name="nama" placeholder="Nama lengkap" value="<?php echo h($nama) ?>" required autofocus>
			</div>
		</div>
		<div class="fa">
			<button type="submit" name="<?php echo $id ? 'update' : 'simpan' ?>" class="btn btn-p"><?php echo $id ? 'Simpan Perubahan' : 'Simpan' ?></button>
			<a href="alternatif.php" class="btn">Batal</a>
		</div>
	</form>
<?php
} else {
	$jmlKriteria = (int)$db->query("select count(*) from topsis_kriteria")->fetchColumn();
	$rows = $db->query("select a.*,
			(select count(*) from topsis_penilaian p where p.id_alternatif=a.id_alternatif) as jml_nilai,
			h.keterangan as ket_alternatif
		from topsis_alternatif a
		left join topsis_hasil h on h.id_alternatif=a.id_alternatif
		order by a.id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	spk_head('user', 'Karyawan', 'Daftar karyawan calon penerima reward bonus.', spk_btn('?page=form', 'Tambah Karyawan', 'plus', 'btn-p'));
	?>
	<div class="tcard">
		<div class="tbar">
			<div class="search"><?php echo spk_ico($ICO['search']) ?><input type="search" placeholder="Cari karyawan..." data-filter="tbl"></div>
			<span class="cnt"><?php echo count($rows) ?> karyawan</span>
		</div>
		<div class="tw">
		<table class="t" id="tbl">
			<thead><tr><th width="60">No</th><th>Karyawan</th><th>Kelengkapan nilai</th><th>Keputusan</th><th class="r" width="110">Aksi</th></tr></thead>
			<tbody>
			<?php if(count($rows) == 0){ ?><tr><td colspan="5" class="empty">Belum ada karyawan. Klik <b>Tambah Karyawan</b> untuk memulai.</td></tr><?php } ?>
			<?php $no = 1; foreach($rows as $r){ $lengkap = ($jmlKriteria > 0 && $r['jml_nilai'] >= $jmlKriteria); ?>
			<tr data-row>
				<td><?php echo $no++ ?></td>
				<td><span class="nm"><?php echo spk_av($r['nama_alternatif']) ?><?php echo h($r['nama_alternatif']) ?></span></td>
				<td><span class="badge <?php echo $lengkap ? 'b-top' : 'b-mid' ?>"><?php echo (int)$r['jml_nilai'] ?>/<?php echo $jmlKriteria ?> kriteria</span></td>
				<td><?php echo badgeKet($lengkap ? $r['ket_alternatif'] : '') ?></td>
				<td class="r"><span class="acts">
					<?php echo spk_icbtn('?page=form&id='.(int)$r['id_alternatif'], 'Edit', 'edit', 'btn-w'); ?>
					<?php echo spk_icbtn('?page=hapus&id='.(int)$r['id_alternatif'], 'Hapus', 'trash', 'btn-r', 'Hapus karyawan ini?'); ?>
				</span></td>
			</tr>
			<?php } ?>
			</tbody>
		</table></div>
	</div>
<?php
}
include "footer.php";
?>
