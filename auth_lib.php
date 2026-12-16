<?php
// =====================================================================
// Pustaka autentikasi & keamanan formulir (dipakai login.php, operator.php,
// ubahpassword.php, header.php).
//
// Kata sandi disimpan dengan password_hash() (bcrypt via PASSWORD_DEFAULT,
// bergaram, lambat disengaja) - menggantikan MD5 yang tanpa garam dan dapat
// dipecahkan miliaran tebakan per detik. Akun lama yang masih ber-hash MD5
// (32 karakter heksadesimal) TETAP bisa login: begitu berhasil, hash-nya
// otomatis diganti ke bcrypt ("rehash saat login"), tanpa perlu reset massal.
// =====================================================================

// Hash tiruan untuk menyamakan waktu respons saat username tidak ada
// (mencegah penyerang menebak username yang valid dari selisih waktu).
define('SPK_HASH_TIRUAN', '$2y$10$9EzD8IkKZnJhiO8CU4srbOhSNvL/KChUrXhKYhKSKL6DHYr8GBt6K');

function spk_hash_password($plain){
	return password_hash((string)$plain, PASSWORD_DEFAULT);
}

// Hash lama = MD5 heksadesimal 32 karakter. Hash bcrypt/argon tidak mungkin berbentuk ini.
function spk_hash_legacy($tersimpan){
	return (bool)preg_match('/^[a-f0-9]{32}$/i', (string)$tersimpan);
}

function spk_verify_password($plain, $tersimpan){
	$tersimpan = (string)$tersimpan;
	if(spk_hash_legacy($tersimpan)){
		return hash_equals(strtolower($tersimpan), md5((string)$plain));
	}
	return password_verify((string)$plain, $tersimpan);
}

// true bila hash perlu diganti: masih MD5, atau algoritma/cost bawaan PHP sudah naik.
function spk_perlu_rehash($tersimpan){
	return spk_hash_legacy($tersimpan) || password_needs_rehash((string)$tersimpan, PASSWORD_DEFAULT);
}

// ---- Token CSRF sederhana (disimpan di sesi) ----
function spk_csrf(){
	if(empty($_SESSION['spk_csrf'])){ $_SESSION['spk_csrf'] = bin2hex(random_bytes(16)); }
	return $_SESSION['spk_csrf'];
}
function spk_csrf_valid(){
	return isset($_POST['csrf'], $_SESSION['spk_csrf']) && hash_equals($_SESSION['spk_csrf'], (string)$_POST['csrf']);
}
function spk_csrf_field(){
	return '<input type="hidden" name="csrf" value="' . htmlspecialchars(spk_csrf(), ENT_QUOTES, 'UTF-8') . '">';
}
?>
