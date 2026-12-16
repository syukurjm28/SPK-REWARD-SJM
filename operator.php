<?php
include "header.php";
$page = isset($_GET['page']) ? $_GET['page'] : "";
$me = (int)$_SESSION['id'];

if($page == 'hapus'){
	if(isset($_GET['id']) && (int)$_GET['id'] !== $me){
		$stmt = $db->prepare("delete from topsis_admin where id_admin=?");
		$stmt->execute(array((int)$_GET['id']));
	}
	?><script>location.href='operator.php'</script><?php
} else if($page == 'form'){
	$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
	$nama = ''; $user = ''; $hak = 'Pimpinan'; $idAlt = 0;
	if($id){
		$s = $db->prepare("select * from topsis_admin where id_admin=?");
		$s->execute(array($id));
		$r = $s->fetch(PDO::FETCH_ASSOC);
		if($r){ $nama = $r['nama_admin']; $user = $r['username']; $hak = $r['hak_akses']; $idAlt = (int)$r['id_alternatif']; } else { $id = 0; }
	}
	$diriSendiri = ($id && $id === $me);
	$daftarKaryawan = $db->query("select * from topsis_alternatif order by nama_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$err = ''; $done = false;
	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$nama = trim($_POST['nama']); $user = trim($_POST['user']); $pass = $_POST['pass'];
		if(!$diriSendiri){
			$hakPost = isset($_POST['hak_akses']) ? $_POST['hak_akses'] : '';
			$hak = in_array($hakPost, array('Admin','Pimpinan','Karyawan')) ? $hakPost : 'Pimpinan';
		}
		$idAlt = ($hak == 'Karyawan' && isset($_POST['id_alternatif'])) ? (int)$_POST['id_alternatif'] : null;
		$cek = $db->prepare("select count(*) from topsis_admin where username=? and id_admin<>?");
		$cek->execute(array($user, $id));
		if($nama === '' || $user === ''){
			$err = 'Nama lengkap dan username wajib diisi.';
		} else if($cek->fetchColumn() > 0){
			$err = 'Username sudah dipakai pengguna lain.';
		} else if(!$id && $pass === ''){
			$err = 'Password wajib diisi untuk pengguna baru.';
		} else if($hak == 'Karyawan' && !$idAlt){
			$err = 'Pilih karyawan yang akan dihubungkan dengan akun berhak-akses Karyawan ini.';
		} else {
			if($id){
				if($pass !== ''){
					$st = $db->prepare("update topsis_admin set nama_admin=?, username=?, hak_akses=?, id_alternatif=?, password=? where id_admin=?");
					$ok = $st->execute(array($nama, $user, $hak, $idAlt, spk_hash_password($pass), $id));
				} else {
					$st = $db->prepare("update topsis_admin set nama_admin=?, username=?, hak_akses=?, id_alternatif=? where id_admin=?");
					$ok = $st->execute(array($nama, $user, $hak, $idAlt, $id));
				}
			} else {
				$st = $db->prepare("insert into topsis_admin (nama_admin,username,password,hak_akses,id_alternatif) values(?,?,?,?,?)");
				$ok = $st->execute(array($nama, $user, spk_hash_password($pass), $hak, $idAlt));
			}
			if($ok){ $done = true; } else { $err = 'Gagal menyimpan data.'; }
		}
	}
	spk_head('op', $id ? 'Edit Operator' : 'Tambah Operator', 'Akun yang dapat masuk ke sistem.', spk_btn('operator.php', 'Kembali', 'back'));
	if($done){ ?><script>location.href='operator.php'</script><?php }
	?>
	<form method="post" class="fcard" autocomplete="off" id="formOperator">
		<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
		<div class="fg">
			<div class="fld full">
				<label for="nama">Nama lengkap</label>
				<input type="text" id="nama" name="nama" value="<?php echo h($nama) ?>" required autofocus>
			</div>
			<div class="fld">
				<label for="user">Username</label>
				<input type="text" id="user" name="user" value="<?php echo h($user) ?>" required>
			</div>
			<div class="fld">
				<label for="hak">Hak akses</label>
				<select id="hak" name="hak_akses" <?php echo $diriSendiri ? 'disabled' : '' ?> onchange="document.getElementById('flKaryawan').style.display = (this.value=='Karyawan') ? '' : 'none'">
					<option value="Admin" <?php echo $hak == 'Admin' ? 'selected' : '' ?>>Admin</option>
					<option value="Pimpinan" <?php echo $hak == 'Pimpinan' ? 'selected' : '' ?>>Pimpinan</option>
					<option value="Karyawan" <?php echo $hak == 'Karyawan' ? 'selected' : '' ?>>Karyawan</option>
				</select>
				<?php if($diriSendiri){ ?><small>Hak akses akun Anda sendiri tidak dapat diubah.</small><?php } ?>
			</div>
			<div class="fld" id="flKaryawan" style="<?php echo $hak == 'Karyawan' ? '' : 'display:none' ?>">
				<label for="id_alternatif">Hubungkan ke karyawan</label>
				<select id="id_alternatif" name="id_alternatif">
					<option value="">Pilih karyawan</option>
					<?php foreach($daftarKaryawan as $k){ ?>
					<option value="<?php echo (int)$k['id_alternatif'] ?>" <?php echo $idAlt == $k['id_alternatif'] ? 'selected' : '' ?>><?php echo h($k['nama_alternatif']) ?></option>
					<?php } ?>
				</select>
				<small>Akun Karyawan hanya bisa melihat hasil penilaian karyawan yang dipilih di sini.</small>
			</div>
			<div class="fld full">
				<label for="pass">Password</label>
				<input type="password" id="pass" name="pass" placeholder="<?php echo $id ? 'Kosongkan jika tidak diubah' : 'Kata sandi' ?>" <?php echo $id ? '' : 'required' ?>>
			</div>
		</div>
		<div class="fa">
			<button type="submit" name="<?php echo $id ? 'update' : 'simpan' ?>" class="btn btn-p"><?php echo $id ? 'Simpan Perubahan' : 'Simpan' ?></button>
			<a href="operator.php" class="btn">Batal</a>
		</div>
	</form>
<?php
} else {
	$rows = $db->query("select a.*, k.nama_alternatif from topsis_admin a
		left join topsis_alternatif k on k.id_alternatif = a.id_alternatif
		order by a.id_admin")->fetchAll(PDO::FETCH_ASSOC);
	spk_head('op', 'Operator', 'Kelola akun pengguna sistem.', spk_btn('?page=form', 'Tambah Operator', 'plus', 'btn-p'));
	?>
	<div class="tcard">
		<div class="tbar">
			<div class="search"><?php echo spk_ico($ICO['search']) ?><input type="search" placeholder="Cari operator..." data-filter="tbl"></div>
			<span class="cnt"><?php echo count($rows) ?> pengguna</span>
		</div>
		<div class="tw">
		<table class="t" id="tbl">
			<thead><tr><th>Nama</th><th>Username</th><th>Hak akses</th><th>Terhubung ke</th><th class="r" width="110">Aksi</th></tr></thead>
			<tbody>
			<?php foreach($rows as $r){ $self = ((int)$r['id_admin'] === $me);
				$kelasHak = $r['hak_akses'] == 'Admin' ? 'b-ok' : ($r['hak_akses'] == 'Karyawan' ? 'b-mid' : 'b-none'); ?>
			<tr data-row>
				<td><span class="nm"><?php echo spk_av($r['nama_admin']) ?><?php echo h($r['nama_admin']) ?><?php if($self){ ?> <span class="badge b-none">Anda</span><?php } ?></span></td>
				<td><?php echo h($r['username']) ?></td>
				<td><span class="badge <?php echo $kelasHak ?>"><?php echo h($r['hak_akses']) ?></span></td>
				<td class="muted"><?php echo $r['nama_alternatif'] ? h($r['nama_alternatif']) : '-' ?></td>
				<td class="r"><span class="acts">
					<?php echo spk_icbtn('?page=form&id='.(int)$r['id_admin'], 'Edit', 'edit', 'btn-w'); ?>
					<?php if(!$self){ echo spk_icbtn('?page=hapus&id='.(int)$r['id_admin'], 'Hapus', 'trash', 'btn-r', 'Hapus operator ini?'); } ?>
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
