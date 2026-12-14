<?php
// Daftar akun yang kata sandinya MASIH ber-hash MD5 lama (belum ditingkatkan ke bcrypt).
//   php tools/cek-password-legacy.php
// Hash lama otomatis ditingkatkan saat pemilik akun berhasil login. Akun yang tidak pernah login
// tetap menyimpan MD5 di database; minta mereka login, atau reset password lewat menu Operator.
if(PHP_SAPI !== 'cli'){ die("Jalankan dari command line.\n"); }
chdir(__DIR__ . '/..');
include "config.php";
$rows = $db->query("select id_admin, username, hak_akses from topsis_admin where password regexp '^[a-fA-F0-9]{32}$' order by id_admin")->fetchAll(PDO::FETCH_ASSOC);
if(count($rows) == 0){ echo "Semua akun sudah memakai hash modern (bcrypt/argon).\n"; exit(0); }
echo count($rows) . " akun masih memakai MD5:\n";
foreach($rows as $r){ printf("  #%-3d %-20s %s\n", $r['id_admin'], $r['username'], $r['hak_akses']); }
exit(1);
