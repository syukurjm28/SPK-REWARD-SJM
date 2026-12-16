<?php
// =====================================================================
// Migrasi skema IDEMPOTEN (aman dijalankan berulang; tidak menghapus data).
//   php tools/migrasi-skema.php
//
// Menyelaraskan database lama dengan kode saat ini:
//  1. topsis_admin.hak_akses  : tambah nilai 'Karyawan'        (peran Karyawan)
//  2. topsis_admin.id_alternatif : kolom baru + FK ke karyawan (login/operator memakainya)
//  3. topsis_admin.password   : VARCHAR(255) untuk hash bcrypt/argon (aman untuk algoritma masa depan)
//  4. topsis_bobot_entropi    : kolom bobot_awal + diterapkan   (bobot subjektif asli tak lagi tertimpa)
//  5. topsis_bobot_adil       : tabel modul Fair-TOPSIS
//  6. Bobot Entropy yang sudah diterapkan di versi lama dicatat statusnya (bobot subjektif asli terlindungi)
// Berjalan di MySQL maupun MariaDB (memeriksa information_schema, bukan "IF NOT EXISTS").
// =====================================================================
if(PHP_SAPI !== 'cli'){ die("Jalankan dari command line: php tools/migrasi-skema.php\n"); }
chdir(__DIR__ . '/..');
include "config.php";
include_once "entropy.php";

function kolom($db, $tbl, $col){
	$st = $db->prepare("select * from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?");
	$st->execute(array($tbl, $col));
	return $st->fetch(PDO::FETCH_ASSOC);
}
function tabelAda($db, $tbl){
	$st = $db->prepare("select count(*) from information_schema.tables where table_schema = database() and table_name = ?");
	$st->execute(array($tbl));
	return $st->fetchColumn() > 0;
}
function fkAda($db, $tbl, $nama){
	$st = $db->prepare("select count(*) from information_schema.table_constraints where table_schema = database() and table_name = ? and constraint_name = ? and constraint_type = 'FOREIGN KEY'");
	$st->execute(array($tbl, $nama));
	return $st->fetchColumn() > 0;
}
function langkah($teks, $sudah, $aksi){
	if($sudah){ echo "  [sudah ada]   $teks\n"; return; }
	$aksi();
	echo "  [DITERAPKAN]  $teks\n";
}

echo "Database: $db_name\n";
foreach(array('topsis_admin', 'topsis_kriteria', 'topsis_alternatif', 'topsis_bobot_entropi') as $t){
	if(!tabelAda($db, $t)){ die("Tabel $t tidak ditemukan - impor db/spk-reward.sql dulu.\n"); }
}

$c = kolom($db, 'topsis_admin', 'hak_akses');
langkah("topsis_admin.hak_akses memuat 'Karyawan'", strpos($c['COLUMN_TYPE'], 'Karyawan') !== false, function() use ($db){
	$db->exec("ALTER TABLE topsis_admin MODIFY hak_akses ENUM('Admin','Pimpinan','Karyawan') NOT NULL DEFAULT 'Pimpinan'");
});

langkah("topsis_admin.id_alternatif", (bool)kolom($db, 'topsis_admin', 'id_alternatif'), function() use ($db){
	$db->exec("ALTER TABLE topsis_admin ADD COLUMN id_alternatif INT(11) NULL AFTER hak_akses");
});
langkah("FK topsis_admin.id_alternatif -> topsis_alternatif", fkAda($db, 'topsis_admin', 'fk_admin_alternatif'), function() use ($db){
	$db->exec("ALTER TABLE topsis_admin ADD CONSTRAINT fk_admin_alternatif FOREIGN KEY (id_alternatif) REFERENCES topsis_alternatif (id_alternatif) ON DELETE SET NULL");
});

$c = kolom($db, 'topsis_admin', 'password');
langkah("topsis_admin.password VARCHAR(255)", (int)$c['CHARACTER_MAXIMUM_LENGTH'] >= 255, function() use ($db){
	$db->exec("ALTER TABLE topsis_admin MODIFY password VARCHAR(255) NOT NULL");
});

langkah("topsis_bobot_entropi.bobot_awal", (bool)kolom($db, 'topsis_bobot_entropi', 'bobot_awal'), function() use ($db){
	$db->exec("ALTER TABLE topsis_bobot_entropi ADD COLUMN bobot_awal DOUBLE NULL");
});
langkah("topsis_bobot_entropi.diterapkan", (bool)kolom($db, 'topsis_bobot_entropi', 'diterapkan'), function() use ($db){
	$db->exec("ALTER TABLE topsis_bobot_entropi ADD COLUMN diterapkan TINYINT(1) NOT NULL DEFAULT 0");
});

langkah("tabel topsis_bobot_adil (Fair-TOPSIS)", tabelAda($db, 'topsis_bobot_adil'), function() use ($db){
	$db->exec("CREATE TABLE topsis_bobot_adil (
		id_kriteria INT(11) NOT NULL, bobot_awal DOUBLE NOT NULL, bobot_adil DOUBLE NOT NULL,
		metode VARCHAR(20) NOT NULL DEFAULT 'proxy', parameter TEXT NULL, diterapkan TINYINT(1) NOT NULL DEFAULT 0,
		dihitung_pada DATETIME NULL, PRIMARY KEY (id_kriteria),
		CONSTRAINT fk_bobotadil_kriteria FOREIGN KEY (id_kriteria) REFERENCES topsis_kriteria (id_kriteria) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

// 6. Bobot Entropy yang diterapkan pada versi lama (belum tercatat) -> catat agar bisa dipulihkan
$leg = entropiDeteksiLegacy($db);
langkah("status bobot Entropy warisan (diterapkan di versi lama) dicatat; bobot subjektif asli aman", $leg === null, function() use ($db){
	$n = entropiPerbaikiStatusLegacy($db);
	echo "                ($n kriteria; bobot resmi TIDAK diubah)\n";
});

$n = (int)$db->query("select count(*) from topsis_admin")->fetchColumn();
$lama = (int)$db->query("select count(*) from topsis_admin where password regexp '^[a-fA-F0-9]{32}$'")->fetchColumn();
echo "\nAkun: $n total, $lama masih ber-hash MD5 lama";
echo $lama > 0 ? " (otomatis ditingkatkan ke bcrypt saat pemiliknya login berikutnya).\n" : ".\n";
echo "Selesai.\n";
