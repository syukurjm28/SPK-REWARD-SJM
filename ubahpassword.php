<?php
include "header.php";
$id = (int)$_SESSION['id'];
$nama = isset($_SESSION['nama']) ? $_SESSION['nama'] : '';
$user = $_SESSION['username'];
$err = ''; $ok = false;

if(isset($_POST['update'])){
	$nama = trim($_POST['nama']); $user = trim($_POST['user']); $pass = $_POST['pass'];
	$cek = $db->prepare("select count(*) from topsis_admin where username=? and id_admin<>?");
	$cek->execute(array($user, $id));
	if($nama === '' || $user === '' || $pass === ''){
		$err = 'Nama lengkap, username, dan password baru wajib diisi.';
	} else if($cek->fetchColumn() > 0){
		$err = 'Username sudah dipakai pengguna lain.';
	} else {
		$st = $db->prepare("update topsis_admin set nama_admin=?, username=?, password=? where id_admin=?");
		if($st->execute(array($nama, $user, spk_hash_password($pass), $id))){
			$_SESSION['nama'] = $nama; $_SESSION['username'] = $user; $ok = true;
		} else { $err = 'Gagal mengubah data.'; }
	}
}
spk_head('key', 'Ubah Password', 'Perbarui profil dan kata sandi akun Anda.', spk_btn($spk_home, 'Kembali', 'back'));
?>
<form method="post" class="fcard" autocomplete="off">
	<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
	<?php if($ok){ ?><div class="alert al-g">Profil dan password berhasil diperbarui.</div><?php } ?>
	<div class="fg">
		<div class="fld full">
			<label for="nama">Nama lengkap</label>
			<input type="text" id="nama" name="nama" value="<?php echo h($nama) ?>" required>
		</div>
		<div class="fld">
			<label for="user">Username</label>
			<input type="text" id="user" name="user" value="<?php echo h($user) ?>" required>
		</div>
		<div class="fld">
			<label for="pass">Password baru</label>
			<input type="password" id="pass" name="pass" placeholder="Kata sandi baru" required>
		</div>
	</div>
	<div class="fa">
		<button type="submit" name="update" class="btn btn-p">Simpan</button>
		<a href="<?php echo $spk_home ?>" class="btn">Batal</a>
	</div>
</form>
<?php
include "footer.php";
?>
