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




?>