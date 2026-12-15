<?php
// ======================================================================
// KONEKSI DATABASE
// Catatan perbaikan: nama database sebelumnya salah ketik ("spk-rewad"),
// sekarang diperbaiki menjadi "spk-reward" (sesuai db/spk-reward.sql).
// ======================================================================
$db_host = "localhost";
$db_name = "spk-reward";
$db_user = "root";
$db_pass = "";

$db_base = "mysql:host=$db_host;dbname=$db_name;charset=utf8mb4";
try {
	$db = new PDO($db_base, $db_user, $db_pass);
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
	die("Koneksi database gagal: " . htmlspecialchars($e->getMessage()));
}

// ======================================================================
// KONFIGURASI GENERATIVE AI (INOVASI)
// Dipakai oleh ai.php untuk membuat narasi analisis hasil perangkingan
// secara otomatis. Sistem TETAP BERFUNGSI PENUH tanpa API key: bila
// AI_API_KEY kosong atau pemanggilan API gagal, ai.php otomatis memakai
// narasi berbasis template (lihat fungsi narasiTemplate() di ai.php),
// jadi fitur ini aman dicoba walau belum punya API key sekalipun.
//
// AI_PROVIDER: 'anthropic' (Claude) atau 'openai' (atau kompatibel OpenAI).
// Sebaiknya isi API key lewat environment variable di server
// (mis. ANTHROPIC_API_KEY) daripada menulis langsung di file ini.
// ======================================================================

?>
