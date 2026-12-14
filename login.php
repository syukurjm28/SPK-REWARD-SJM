<?php
session_start();
include "config.php";
include_once "auth_lib.php";

// Jika sudah login, langsung ke beranda
if(isset($_SESSION['username'])){
	header("Location: index.php");
	exit;
}

$error = "";
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username']) && isset($_POST['password'])){
	$user = trim($_POST['username']);
	$pass = (string)$_POST['password'];
	$hak_akses = isset($_POST['hak_akses']) ? $_POST['hak_akses'] : '';

	// Cari akun berdasarkan username + hak akses, LALU verifikasi kata sandi di PHP
	// (password_verify tidak bisa dipakai di klausa WHERE karena hash bergaram).
	$stmt = $db->prepare("SELECT * FROM topsis_admin WHERE username=? AND hak_akses=? LIMIT 1");
	$stmt->execute(array($user, $hak_akses));
	$row = $stmt->fetch(PDO::FETCH_ASSOC);

	$valid = false;
	if($row){
		$valid = spk_verify_password($pass, $row['password']);
	} else {
		password_verify($pass, SPK_HASH_TIRUAN); // samakan waktu respons; hasilnya dibuang
	}

	if($valid){
		// Akun lama ber-hash MD5 (atau hash dengan cost usang) otomatis ditingkatkan ke bcrypt.
		if(spk_perlu_rehash($row['password'])){
			try {
				$up = $db->prepare("UPDATE topsis_admin SET password=? WHERE id_admin=?");
				$up->execute(array(spk_hash_password($pass), $row['id_admin']));
			} catch(PDOException $e){ /* gagal upgrade tidak boleh menggagalkan login */ }
		}
		session_regenerate_id(true); // cegah session fixation
		$_SESSION['id'] = $row['id_admin'];
		$_SESSION['nama'] = $row['nama_admin'];
		$_SESSION['username'] = $row['username'];
		$_SESSION['hak_akses'] = $row['hak_akses'];
		// Khusus akun berhak-akses 'Karyawan': simpan id karyawan yang terhubung, supaya
		// profil-saya.php tahu data siapa yang boleh ditampilkan (lihat header.php).
		// Kolom id_alternatif bernilai NULL untuk Admin/Pimpinan; isset() menjaga kompatibilitas
		// dengan database lama yang belum dimigrasi (jalankan tools/migrasi-skema.php).
		$_SESSION['id_alternatif'] = isset($row['id_alternatif']) ? $row['id_alternatif'] : null;
		header("Location: " . ($row['hak_akses'] == 'Karyawan' ? 'profil-saya.php' : 'index.php'));
		exit;
	} else {
		$error = "Username, password, atau hak akses salah. Silakan coba lagi.";
	}
}
$oldUser = isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '';
$oldHak  = isset($_POST['hak_akses']) ? $_POST['hak_akses'] : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8"/>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Login | SPK Sukses Mandiri</title>
	<style>
		*{box-sizing:border-box;margin:0;padding:0}
		html,body{height:100%}
		body{
			font-family:"Segoe UI",system-ui,-apple-system,Roboto,Arial,sans-serif;
			background:#0e3a6e url("gambar/sm2.jpg") center/cover no-repeat fixed;
			color:#1f2937;
			display:flex;align-items:center;justify-content:center;
			padding:24px;position:relative;
		}
		body::before{
			content:"";position:fixed;inset:0;
			background:linear-gradient(135deg,rgba(8,30,70,.55),rgba(10,100,110,.35));
		}
		.wrap{position:relative;width:100%;max-width:420px;text-align:center}
		.brand{color:#fff;margin-bottom:22px}
		.logo{
			width:68px;height:68px;margin:0 auto 14px;border-radius:20px;
			background:linear-gradient(135deg,#22c1a7,#1d7fd1);
			display:flex;align-items:center;justify-content:center;
			box-shadow:0 10px 30px rgba(0,0,0,.3);
		}
		.logo svg{width:36px;height:36px}
		.brand h1{font-size:24px;font-weight:600;letter-spacing:.3px}
		.brand p{font-size:14px;opacity:.85;margin-top:4px}
		.card{
			background:rgba(255,255,255,.95);
			border-radius:18px;padding:32px 30px;text-align:left;
			box-shadow:0 20px 50px rgba(0,0,0,.35);
		}
		.card h2{font-size:20px;margin-bottom:4px}
		.card .sub{font-size:13.5px;color:#6b7280;margin-bottom:22px}
		.alert{
			background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;
			padding:10px 12px;border-radius:10px;font-size:13.5px;margin-bottom:16px;
		}
		.field{margin-bottom:16px}
		label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#374151}
		.input{position:relative}
		.input svg.ico{
			position:absolute;left:12px;top:50%;transform:translateY(-50%);
			width:18px;height:18px;color:#9ca3af;pointer-events:none;
		}
		input,select{
			width:100%;height:46px;padding:0 14px 0 40px;
			border:1.5px solid #e5e7eb;border-radius:10px;
			font-size:14.5px;font-family:inherit;color:#111827;background:#f9fafb;
			transition:border-color .2s, box-shadow .2s, background .2s;outline:none;
		}
		select{appearance:none;-webkit-appearance:none;cursor:pointer;
			background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' stroke='%239ca3af' stroke-width='2' viewBox='0 0 24 24'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
			background-repeat:no-repeat;background-position:right 12px center}
		input:focus,select:focus{
			border-color:#1d7fd1;background-color:#fff;
			box-shadow:0 0 0 4px rgba(29,127,209,.15);
		}
		#pass{padding-right:44px}
		.toggle{
			position:absolute;right:6px;top:50%;transform:translateY(-50%);
			width:34px;height:34px;border:0;background:transparent;cursor:pointer;
			color:#9ca3af;border-radius:8px;display:flex;align-items:center;justify-content:center;
		}
		.toggle:hover{color:#1d7fd1;background:#eef2f7}
		.toggle svg{width:18px;height:18px}
		.btn{
			width:100%;height:48px;margin-top:6px;border:0;border-radius:10px;cursor:pointer;
			font-size:15px;font-weight:600;color:#fff;font-family:inherit;
			background:linear-gradient(135deg,#1aa88f,#1d7fd1);
			box-shadow:0 8px 20px rgba(29,127,209,.35);
			transition:transform .15s, box-shadow .15s, opacity .15s;
		}
		.btn:hover{transform:translateY(-1px);box-shadow:0 12px 24px rgba(29,127,209,.45)}
		.btn:active{transform:translateY(0)}
		.btn:disabled{opacity:.7;cursor:wait}
		.foot{color:rgba(255,255,255,.8);font-size:12.5px;margin-top:20px}
		@media (max-width:480px){.card{padding:26px 22px}}
	</style>
</head>
<body>
	<div class="wrap">
		<div class="brand">
			<div class="logo">
				<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M3 21h18"/><path d="M5 21V10l5 3V10l5 3V6h4v15"/>
				</svg>
			</div>
			<h1>Pabrik Plastik "Sukses Mandiri"</h1>
			<p>SPK Penerima Reward Bonus Metode TOPSIS</p>
		</div>

		<div class="card">
			<h2>Selamat Datang</h2>
			<p class="sub">Masuk untuk melanjutkan ke sistem</p>

			<?php if($error != ""){ ?>
			<div class="alert"><?php echo htmlspecialchars($error); ?></div>
			<?php } ?>

			<form method="post" id="formLogin" autocomplete="off">
				<div class="field">
					<label for="username">Username</label>
					<div class="input">
						<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
						<input type="text" id="username" name="username" placeholder="Masukkan username" value="<?php echo $oldUser; ?>" required autofocus>
					</div>
				</div>

				<div class="field">
					<label for="pass">Password</label>
					<div class="input">
						<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
						<input type="password" id="pass" name="password" placeholder="Masukkan password" required>
						<button type="button" class="toggle" id="togglePass" aria-label="Tampilkan password">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
						</button>
					</div>
				</div>

				<div class="field">
					<label for="hak_akses">Hak Akses</label>
					<div class="input">
						<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/></svg>
						<select id="hak_akses" name="hak_akses" required>
							<option value="" disabled <?php echo $oldHak=='' ? 'selected' : ''; ?>>Pilih hak akses</option>
							<option value="Admin" <?php echo $oldHak=='Admin' ? 'selected' : ''; ?>>Admin</option>
							<option value="Pimpinan" <?php echo $oldHak=='Pimpinan' ? 'selected' : ''; ?>>Pimpinan</option>
							<option value="Karyawan" <?php echo $oldHak=='Karyawan' ? 'selected' : ''; ?>>Karyawan</option>
						</select>
					</div>
				</div>

				<button type="submit" class="btn" id="btnMasuk">Masuk</button>
			</form>
		</div>

		<p class="foot">&copy; <?php echo date('Y'); ?> Pabrik Plastik "Sukses Mandiri"</p>
	</div>

	<script>
		var pass = document.getElementById('pass');
		document.getElementById('togglePass').addEventListener('click', function(){
			pass.type = (pass.type === 'password') ? 'text' : 'password';
		});
		document.getElementById('formLogin').addEventListener('submit', function(){
			var b = document.getElementById('btnMasuk');
			b.disabled = true;
			b.textContent = 'Memproses...';
		});
	</script>
</body>
</html>
