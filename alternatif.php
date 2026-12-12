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
	$nama = ''; $jk = ''; $shift = ''; $masaKerja = '';
	if($id){
		$s = $db->prepare("select a.*, s.jenis_kelamin, s.masa_kerja_tahun, s.shift
			from topsis_alternatif a left join topsis_atribut_sensitif s on s.id_alternatif=a.id_alternatif
			where a.id_alternatif=?");
		$s->execute(array($id));
		$r = $s->fetch(PDO::FETCH_ASSOC);
		if($r){
			$nama = $r['nama_alternatif']; $jk = $r['jenis_kelamin']; $shift = $r['shift']; $masaKerja = $r['masa_kerja_tahun'];
		} else { $id = 0; }
	}
	$err = ''; $done = false;
	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$nama = trim($_POST['nama']);
		$jk = isset($_POST['jenis_kelamin']) && in_array($_POST['jenis_kelamin'], array('L','P')) ? $_POST['jenis_kelamin'] : null;
		$shift = isset($_POST['shift']) && in_array($_POST['shift'], array('Pagi','Siang','Malam')) ? $_POST['shift'] : null;
		$masaKerjaRaw = trim(str_replace(',', '.', isset($_POST['masa_kerja_tahun']) ? $_POST['masa_kerja_tahun'] : ''));
		$masaKerja = ($masaKerjaRaw !== '' && is_numeric($masaKerjaRaw)) ? (float)$masaKerjaRaw : null;
		if($nama === ''){
			$err = 'Nama karyawan wajib diisi.';
		} else {
			if($id){
				$st = $db->prepare("update topsis_alternatif set nama_alternatif=? where id_alternatif=?");
				$ok = $st->execute(array($nama, $id));
			} else {
				$st = $db->prepare("insert into topsis_alternatif(nama_alternatif) values(?)");
				$ok = $st->execute(array($nama));
				if($ok){ $id = (int)$db->lastInsertId(); }
			}
			if($ok){
				$upd = $db->prepare("insert into topsis_atribut_sensitif (id_alternatif, jenis_kelamin, masa_kerja_tahun, shift)
					values (?,?,?,?)
					on duplicate key update jenis_kelamin=values(jenis_kelamin), masa_kerja_tahun=values(masa_kerja_tahun), shift=values(shift)");
				$upd->execute(array($id, $jk, $masaKerja, $shift));
				$done = true;
			} else { $err = 'Gagal menyimpan data.'; }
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
		<div class="fg" style="margin-top:6px">
			<div class="fld full">
				<label style="margin-bottom:2px">Atribut untuk Audit Keadilan (opsional)</label>
				<small class="muted" style="display:block;margin-bottom:10px">
					Field di bawah ini <b>TIDAK</b> dipakai dalam perhitungan TOPSIS/SAW sama sekali - hanya untuk
					menguji potensi bias hasil keputusan di menu <a href="audit-keadilan.php">Audit Keadilan</a>.
					Boleh dikosongkan.
				</small>
			</div>
			<div class="fld">
				<label for="jenis_kelamin">Jenis kelamin</label>
				<select id="jenis_kelamin" name="jenis_kelamin">
					<option value="">- Tidak diisi -</option>
					<option value="L" <?php echo $jk == 'L' ? 'selected' : '' ?>>Laki-laki</option>
					<option value="P" <?php echo $jk == 'P' ? 'selected' : '' ?>>Perempuan</option>
				</select>
			</div>
			<div class="fld">
				<label for="shift">Shift kerja</label>
				<select id="shift" name="shift">
					<option value="">- Tidak diisi -</option>
					<?php foreach(array('Pagi','Siang','Malam') as $sh){ ?>
					<option value="<?php echo $sh ?>" <?php echo $shift == $sh ? 'selected' : '' ?>><?php echo $sh ?></option>
					<?php } ?>
				</select>
			</div>
			<div class="fld">
				<label for="masa_kerja_tahun">Masa kerja (tahun)</label>
				<input type="text" id="masa_kerja_tahun" name="masa_kerja_tahun" inputmode="decimal" placeholder="contoh: 2.5" value="<?php echo h($masaKerja) ?>">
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
