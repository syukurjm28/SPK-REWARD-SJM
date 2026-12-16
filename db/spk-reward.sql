-- =====================================================================
-- SPK PENERIMA REWARD BONUS - Pabrik Plastik "Sukses Mandiri"
-- DATABASE BARU (dibangun dari nol)
--
-- Catatan urutan tabel: tabel sengaja dibuat sesuai urutan ketergantungan
-- foreign key (yang DIRUJUK dibuat lebih dulu daripada yang MERUJUK), karena
-- sebagian server MySQL/MariaDB (tergantung versi & konfigurasi) MENOLAK
-- CREATE TABLE dengan foreign key yang merujuk ke tabel yang belum ada, bahkan
-- saat FOREIGN_KEY_CHECKS=0. SET FOREIGN_KEY_CHECKS=0 di bawah ini tetap
-- dipasang supaya proses DROP TABLE (saat re-impor di atas database yang sudah
-- ada) tidak gagal karena urutan penghapusan, tapi urutan CREATE TABLE-nya
-- sendiri TIDAK mengandalkan trik itu lagi.
--
-- Perubahan utama dari database lama (skema lama berprefix saw_; arsip dumpnya sudah dihapus dari repo):
-- 1. Semua tabel inti diganti nama dari prefix "saw_" (sisa metode lama)
--    menjadi "topsis_" karena metode yang benar-benar dipakai sistem ini
--    adalah TOPSIS (lihat topsis.php, execute-rangking.php, laporan.php).
-- 2. Kolom hasil perhitungan (dulu nyempil di tabel alternatif: nilai_utility,
--    hasil_alternatif, ket_alternatif) dipisah ke tabel hasil tersendiri per
--    metode: topsis_hasil & saw_hasil. Tabel master jadi bersih, dan setiap
--    metode punya "rumah" tabelnya sendiri -> gampang dibandingkan / dipakai
--    ulang, dan konsisten dengan instruksi "nama tabel disesuaikan dengan
--    metode yang digunakan".
-- 3. Tabel admin diperbaiki: kolom hak_akses yang dipakai login.php/operator.php
--    tapi HILANG di database lama, sekarang ditambahkan (ini bug nyata di
--    proyek lama yang bikin login gagal jika dicoba apa adanya).
-- 4. INOVASI #1 - metode pembanding: tabel saw_hasil untuk metode SAW
--    (Simple Additive Weighting) yang dihitung dari data mentah yang sama,
--    supaya hasil TOPSIS bisa diuji konsistensinya lewat menu Perbandingan Metode.
-- 5. INOVASI #2 - Generative AI: tabel ai_insight menyimpan narasi analisis
--    hasil perangkingan yang dibuat otomatis oleh AI (atau template cadangan
--    bila API key belum diisi), ditampilkan di menu Analisis AI & laporan cetak.
-- 6. INOVASI #3 - Pembobotan hybrid Entropy: tabel topsis_bobot_entropi menyimpan
--    bobot kriteria yang dihitung OBJEKTIF dari sebaran data penilaian (metode
--    Entropy Shannon), digabung dengan bobot subjektif Admin, untuk mengurangi
--    bias subjektivitas penentuan bobot (menu Pembobotan Kriteria). Analisis
--    Sensitivitas (menu terpisah, tanpa tabel baru) menguji ketahanan hasil
--    perangkingan terhadap perubahan bobot tersebut.
-- 7. INOVASI #4 - Audit Keadilan (fairness check): tabel topsis_atribut_sensitif
--    menyimpan atribut yang SENGAJA TIDAK dipakai sebagai kriteria penilaian
--    (jenis kelamin, masa kerja, shift) - field ini opsional dan hanya dipakai
--    untuk menguji apakah hasil keputusan TOPSIS berkorelasi mencurigakan
--    dengan atribut yang seharusnya tidak relevan (lihat menu Audit Keadilan).
--    Simulasi What-If (menu terpisah, tanpa tabel baru, murni di memori) tidak
--    perlu tabel karena tidak pernah menyimpan hasil simulasinya ke database.
-- 8. INOVASI #6 - Transparansi personal + AI coaching: hak_akses di topsis_admin
--    ditambah nilai 'Karyawan', dan kolom id_alternatif menghubungkan akun itu
--    ke SATU baris di topsis_alternatif. Akun Karyawan hanya boleh membuka
--    profil-saya.php (lihat header.php) yang menampilkan hasil penilaiannya
--    SENDIRI saja beserta penjelasan naratif personal dari AI tentang kriteria
--    mana yang perlu ditingkatkan - memakai tabel ai_insight yang sama dengan
--    kolom id_alternatif diisi (bukan null seperti narasi umum untuk Pimpinan).
-- 9. PERBAIKAN - Analisis Hibrida (bagian dari proyek ASLI, bukan buatan sesi
--    ini): hibrida.php/hibrida_lib.php menggabungkan 4 metode (TOPSIS, SAW, WP,
--    VIKOR) jadi satu konsensus peringkat (Borda), lengkap dengan uji kondisi
--    VIKOR formal (C1/C2) dan uji ketahanan Monte Carlo - analisis paling
--    canggih di proyek ini. File ini sebelumnya RUSAK karena masih memakai nama
--    tabel lama (saw_kriteria, saw_alternatif, saw_alternatif_kriteria) dari
--    sebelum skema disusun ulang, dan tabel hasilnya sendiri (dulu "saw_hibrida")
--    sekarang dibuat di sini sebagai hibrida_hasil & hibrida_uji_vikor supaya
--    konsisten dengan tabel lain (ENGINE InnoDB, utf8mb4, foreign key). Halaman
--    ini juga sebelumnya tidak terhubung ke menu manapun - sudah ditambahkan ke
--    header.php dan laporan.php (kategori=hibrida).
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `spk-reward` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `spk-reward`;

-- ----------------------------
-- Tabel: topsis_kriteria
-- Master kriteria penilaian beserta bobotnya (total bobot idealnya = 1).
-- Dibuat PALING AWAL karena dirujuk oleh topsis_sub_kriteria & topsis_penilaian.
-- ----------------------------
DROP TABLE IF EXISTS `topsis_kriteria`;
CREATE TABLE `topsis_kriteria` (
  `id_kriteria`    INT(11) NOT NULL AUTO_INCREMENT,
  `nama_kriteria`  VARCHAR(45) NOT NULL,
  `bobot_kriteria` DOUBLE NOT NULL,
  PRIMARY KEY (`id_kriteria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `topsis_kriteria` (`id_kriteria`,`nama_kriteria`,`bobot_kriteria`) VALUES
(1, 'Kehadiran',       0.25),
(2, 'Kualitas Kerja',  0.25),
(3, 'Produktivitas',   0.20),
(4, 'Kedisiplinan',    0.15),
(5, 'Kerjasama',       0.15);

-- ----------------------------
-- Tabel: topsis_sub_kriteria
-- Skala penilaian (1-5) untuk tiap kriteria.
-- ----------------------------
-- Kolom `indikator` (INOVASI) berisi rubrik/kriteria pengukuran yang konkret dan
-- terukur untuk tiap level skor, supaya penilai di lapangan punya acuan yang
-- jelas (bukan cuma label abstrak "Baik"/"Cukup") - lihat juga panduan.php.
DROP TABLE IF EXISTS `topsis_sub_kriteria`;
CREATE TABLE `topsis_sub_kriteria` (
  `id_sub_kriteria`    INT(11) NOT NULL AUTO_INCREMENT,
  `nama_sub_kriteria`  VARCHAR(45) NOT NULL,
  `nilai_sub_kriteria` DOUBLE NOT NULL,
  `id_kriteria`        INT(11) NOT NULL,
  `indikator`          TEXT NULL,
  PRIMARY KEY (`id_sub_kriteria`),
  KEY `fk_subkriteria_kriteria` (`id_kriteria`),
  CONSTRAINT `fk_subkriteria_kriteria` FOREIGN KEY (`id_kriteria`) REFERENCES `topsis_kriteria` (`id_kriteria`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `topsis_sub_kriteria` (`nama_sub_kriteria`,`nilai_sub_kriteria`,`id_kriteria`,`indikator`) VALUES
-- Kehadiran (id_kriteria=1)
('Sangat Baik',5,1,'Tingkat kehadiran 100% dalam periode penilaian; tidak pernah terlambat maupun pulang lebih awal tanpa izin.'),
('Baik',4,1,'Tingkat kehadiran minimal 95%; maksimal 1 kali keterlambatan dengan alasan yang wajar.'),
('Cukup',3,1,'Tingkat kehadiran 90-94%; 2-3 kali terlambat atau izin tidak masuk kerja.'),
('Kurang',2,1,'Tingkat kehadiran 80-89%; lebih dari 3 kali terlambat/alpa tanpa keterangan dalam sebulan.'),
('Sangat Kurang',1,1,'Tingkat kehadiran di bawah 80%; sering tidak masuk kerja tanpa keterangan (alpa).'),
-- Kualitas Kerja (id_kriteria=2)
('Sangat Baik',5,2,'Hasil kerja secara konsisten sesuai atau melebihi standar mutu perusahaan; nyaris tanpa kesalahan/reject produk dan jarang memerlukan pengawasan ulang.'),
('Baik',4,2,'Hasil kerja umumnya sesuai standar mutu; tingkat reject/kesalahan produk rendah dan jarang perlu perbaikan ulang.'),
('Cukup',3,2,'Hasil kerja cukup memenuhi standar mutu; namun sesekali masih ditemukan reject/kesalahan yang perlu diperbaiki.'),
('Kurang',2,2,'Hasil kerja sering di bawah standar mutu; tingkat reject/kesalahan produk cukup tinggi dan perlu pengawasan lebih ketat.'),
('Sangat Kurang',1,2,'Hasil kerja jauh dari standar mutu; tingkat reject/kesalahan produk tinggi dan berulang meski sudah diberi arahan.'),
-- Produktivitas (id_kriteria=3)
('Sangat Baik',5,3,'Pencapaian target produksi/output kerja secara konsisten di atas 110% dari target harian/bulanan yang ditetapkan.'),
('Baik',4,3,'Pencapaian target produksi/output kerja berada pada kisaran 100-110% dari target yang ditetapkan.'),
('Cukup',3,3,'Pencapaian target produksi/output kerja berada pada kisaran 85-99% dari target yang ditetapkan.'),
('Kurang',2,3,'Pencapaian target produksi/output kerja berada pada kisaran 70-84% dari target yang ditetapkan.'),
('Sangat Kurang',1,3,'Pencapaian target produksi/output kerja di bawah 70% dari target yang ditetapkan.'),
-- Kedisiplinan (id_kriteria=4)
('Sangat Baik',5,4,'Selalu mematuhi seluruh SOP, K3 (keselamatan kerja), dan peraturan perusahaan tanpa pernah mendapat teguran.'),
('Baik',4,4,'Umumnya patuh terhadap SOP dan peraturan perusahaan; pernah mendapat teguran lisan ringan sebanyak 1 kali.'),
('Cukup',3,4,'Cukup patuh terhadap SOP dan peraturan perusahaan; pernah mendapat 2-3 kali teguran lisan.'),
('Kurang',2,4,'Beberapa kali melanggar SOP/peraturan perusahaan dan pernah menerima teguran tertulis ringan dari atasan.'),
('Sangat Kurang',1,4,'Sering melanggar SOP/peraturan perusahaan; pernah menerima Surat Peringatan (SP) tertulis dari atasan.'),
-- Kerjasama (id_kriteria=5)
('Sangat Baik',5,5,'Sangat aktif membantu rekan kerja, berinisiatif menyelesaikan masalah tim, dan menjadi panutan dalam kekompakan kerja tim/shift.'),
('Baik',4,5,'Kooperatif dan mudah diajak bekerja sama dengan rekan kerja maupun lintas shift/bagian.'),
('Cukup',3,5,'Cukup kooperatif dalam tim; namun kadang kurang responsif terhadap permintaan bantuan rekan kerja.'),
('Kurang',2,5,'Kurang kooperatif, cenderung bekerja sendiri dan jarang membantu rekan kerja dalam tim/shift.'),
('Sangat Kurang',1,5,'Sulit bekerja sama dengan tim; sering menimbulkan gesekan/konflik dengan rekan kerja atau shift lain.');

-- ----------------------------
-- Tabel: topsis_alternatif
-- Master karyawan (alternatif) yang dinilai. Sengaja TIDAK berisi kolom hasil
-- apapun -> hasil tiap metode punya tabel sendiri (lihat di bawah). Dibuat di
-- sini (sebelum topsis_admin & topsis_penilaian) karena kedua tabel itu merujuk
-- ke sini lewat foreign key.
-- ----------------------------
DROP TABLE IF EXISTS `topsis_alternatif`;
CREATE TABLE `topsis_alternatif` (
  `id_alternatif`   INT(11) NOT NULL AUTO_INCREMENT,
  `nama_alternatif` VARCHAR(45) NOT NULL,
  PRIMARY KEY (`id_alternatif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `topsis_alternatif` (`id_alternatif`,`nama_alternatif`) VALUES
(1,'Andi Prasetyo'),(2,'Budi Santoso'),(3,'Citra Lestari'),(4,'Dewi Anggraini'),(5,'Eko Wijaya'),
(6,'Fajar Nugroho'),(7,'Gita Permata'),(8,'Hendra Gunawan'),(9,'Indah Safitri'),(10,'Joko Susilo');

-- ----------------------------
-- Tabel: topsis_admin
-- Akun pengguna sistem (Admin, Pimpinan, Karyawan). Dibuat SETELAH topsis_alternatif
-- karena kolom id_alternatif di bawah merujuk ke sana.
-- ----------------------------
-- Kolom `id_alternatif` (INOVASI) menghubungkan akun berhak-akses 'Karyawan' ke
-- SATU baris karyawan di topsis_alternatif, supaya akun itu hanya bisa melihat
-- hasil penilaiannya sendiri lewat profil-saya.php - lihat header.php untuk
-- pembatasan aksesnya. NULL untuk akun Admin/Pimpinan (tidak terhubung ke satu
-- karyawan tertentu).
DROP TABLE IF EXISTS `topsis_admin`;
CREATE TABLE `topsis_admin` (
  `id_admin`      INT(11) NOT NULL AUTO_INCREMENT,
  `nama_admin`    VARCHAR(80) NOT NULL,
  `username`      VARCHAR(45) NOT NULL,
  `password`      VARCHAR(255) NOT NULL,   -- hash bcrypt (password_hash); akun lama ber-MD5 otomatis ditingkatkan saat login
  `hak_akses`     ENUM('Admin','Pimpinan','Karyawan') NOT NULL DEFAULT 'Pimpinan',
  `id_alternatif` INT(11) NULL,
  PRIMARY KEY (`id_admin`),
  UNIQUE KEY `uq_username` (`username`),
  KEY `fk_admin_alternatif` (`id_alternatif`),
  CONSTRAINT `fk_admin_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Akun contoh (password disimpan sebagai MD5): admin/admin123, pimpinan/pimpinan123, andi/karyawan123
-- (silakan ganti password setelah login pertama)
-- Akun 'andi' (Karyawan) terhubung ke karyawan id=1 (Andi Prasetyo) di atas.
INSERT INTO `topsis_admin` (`id_admin`,`nama_admin`,`username`,`password`,`hak_akses`,`id_alternatif`) VALUES
(1, 'Administrator Sistem', 'admin', '$2y$10$nu1ZMUOXe24j19GynskrSOXBS8SAIJFYuQYvgP2PeQoc/Bc78wxni', 'Admin', NULL),
(2, 'Pimpinan Perusahaan',  'pimpinan', '$2y$10$uW0ZmjrUbyilEHADGRA1aeYC7ivLYI4RqSoCvPxA8uKOek636D5D.', 'Pimpinan', NULL),
(3, 'Andi Prasetyo', 'andi', '$2y$10$0EtjLRw4Td20fRkSEYACEuvbwv.zkhIjZgOT9crQIzVaHmx6IvB1W', 'Karyawan', 1);

-- ----------------------------
-- Tabel: hibrida_hasil & hibrida_uji_vikor  (metode pembanding / INOVASI: Analisis Hibrida)
-- PERBAIKAN: file hibrida.php/hibrida_lib.php (bagian dari proyek asli) sebelumnya
-- membuat tabel ini sendiri saat runtime dengan nama "saw_hibrida"/"saw_hibrida_uji"
-- (prefix lama, ENGINE default/MyISAM, charset utf8 tanpa foreign key). Supaya
-- konsisten dengan seluruh tabel lain di skema ini (nama tabel mengikuti metode,
-- InnoDB, utf8mb4, foreign key dengan ON DELETE CASCADE), tabelnya dibuat di sini
-- dengan nama & struktur baru; hy_pastikan_tabel() di hibrida_lib.php tetap
-- menjaga (CREATE TABLE IF NOT EXISTS) sebagai jaring pengaman bila skema ini
-- belum sempat diimpor ulang.
-- ----------------------------
DROP TABLE IF EXISTS `hibrida_hasil`;
CREATE TABLE `hibrida_hasil` (
  `id_alternatif`    INT(11) NOT NULL,
  `peringkat`        INT(11) NOT NULL,
  `rata_peringkat`   DECIMAL(6,2) NOT NULL,
  `r_topsis`         INT(11) NOT NULL,
  `r_saw`            INT(11) NOT NULL,
  `r_wp`             INT(11) NOT NULL,
  `r_vikor`          INT(11) NOT NULL,
  `stabilitas`       DECIMAL(5,2) NOT NULL,
  `alpha`            INT(11) NOT NULL,
  `dihitung`         DATETIME NOT NULL,
  `vik_s`            DECIMAL(10,6) NULL,
  `vik_r`            DECIMAL(10,6) NULL,
  `vik_q`            DECIMAL(10,6) NULL,
  PRIMARY KEY (`id_alternatif`),
  CONSTRAINT `fk_hibridahasil_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `hibrida_uji_vikor`;
CREATE TABLE `hibrida_uji_vikor` (
  `id`         TINYINT NOT NULL,
  `alpha`      INT(11) NOT NULL,
  `v`          DECIMAL(3,2) NOT NULL,
  `n_sim`      INT(11) NOT NULL,
  `gangguan`   INT(11) NOT NULL,
  `dq`         DECIMAL(8,6) NOT NULL,
  `selisih`    DECIMAL(8,6) NOT NULL,
  `c1`         TINYINT NOT NULL,
  `c2`         TINYINT NOT NULL,
  `himpunan`   TEXT NOT NULL,
  `bobot`      TEXT NOT NULL,
  `dihitung`   DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Tabel: topsis_penilaian
-- Nilai mentah tiap karyawan per kriteria (data input, dipakai bersama oleh
-- SEMUA metode perangkingan - baik TOPSIS maupun SAW pembanding).
-- ----------------------------
DROP TABLE IF EXISTS `topsis_penilaian`;
CREATE TABLE `topsis_penilaian` (
  `id_alternatif`   INT(11) NOT NULL,
  `id_kriteria`     INT(11) NOT NULL,
  `nilai_penilaian` DOUBLE NOT NULL,
  PRIMARY KEY (`id_alternatif`,`id_kriteria`),
  KEY `fk_penilaian_kriteria` (`id_kriteria`),
  CONSTRAINT `fk_penilaian_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE,
  CONSTRAINT `fk_penilaian_kriteria` FOREIGN KEY (`id_kriteria`) REFERENCES `topsis_kriteria` (`id_kriteria`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `topsis_penilaian` (`id_alternatif`,`id_kriteria`,`nilai_penilaian`) VALUES
(1,1,5),(1,2,5),(1,3,4),(1,4,5),(1,5,5),
(2,1,4),(2,2,4),(2,3,5),(2,4,4),(2,5,4),
(3,1,5),(3,2,4),(3,3,4),(3,4,5),(3,5,4),
(4,1,3),(4,2,4),(4,3,3),(4,4,4),(4,5,5),
(5,1,4),(5,2,3),(5,3,4),(5,4,3),(5,5,3),
(6,1,2),(6,2,3),(6,3,3),(6,4,2),(6,5,3),
(7,1,5),(7,2,5),(7,3,5),(7,4,4),(7,5,5),
(8,1,3),(8,2,2),(8,3,3),(8,4,3),(8,5,2),
(9,1,4),(9,2,5),(9,3,4),(9,4,4),(9,5,4),
(10,1,2),(10,2,2),(10,3,2),(10,4,3),(10,5,2);

-- ----------------------------
-- Tabel: topsis_hasil  (metode utama: TOPSIS)
-- Hasil akhir perhitungan TOPSIS per karyawan. Diisi/di-update setiap kali
-- menu "Eksekusi Perangkingan" dijalankan (lihat topsis.php::hitungTopsis()).
-- ----------------------------
DROP TABLE IF EXISTS `topsis_hasil`;
CREATE TABLE `topsis_hasil` (
  `id_alternatif`     INT(11) NOT NULL,
  `jarak_positif`     DOUBLE NOT NULL DEFAULT 0,
  `jarak_negatif`     DOUBLE NOT NULL DEFAULT 0,
  `nilai_preferensi`  DOUBLE NOT NULL DEFAULT 0,
  `peringkat`         INT(11) NOT NULL DEFAULT 0,
  `keterangan`        VARCHAR(30) NOT NULL DEFAULT 'Belum Dinilai',
  `diproses_pada`     DATETIME NULL,
  PRIMARY KEY (`id_alternatif`),
  CONSTRAINT `fk_topsishasil_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Tabel: saw_hasil  (metode pembanding / INOVASI: SAW)
-- Hasil akhir perhitungan SAW (Simple Additive Weighting) per karyawan, dari
-- data mentah yang SAMA dengan TOPSIS (topsis_penilaian) - dipakai menu
-- "Perbandingan Metode" untuk menguji kekonsistenan rekomendasi.
-- ----------------------------
DROP TABLE IF EXISTS `saw_hasil`;
CREATE TABLE `saw_hasil` (
  `id_alternatif`  INT(11) NOT NULL,
  `nilai_utility`  DOUBLE NOT NULL DEFAULT 0,
  `peringkat`      INT(11) NOT NULL DEFAULT 0,
  `keterangan`     VARCHAR(30) NOT NULL DEFAULT 'Belum Dinilai',
  `diproses_pada`  DATETIME NULL,
  PRIMARY KEY (`id_alternatif`),
  CONSTRAINT `fk_sawhasil_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Tabel: ai_insight  (INOVASI: Generative AI)
-- Narasi analisis hasil perangkingan yang dibuat otomatis oleh Generative AI
-- (atau template cadangan jika API key belum dikonfigurasi). id_alternatif
-- NULL = ringkasan umum seluruh karyawan (untuk Pimpinan); terisi = narasi
-- personal satu karyawan (metode='topsis-personal', untuk profil-saya.php).
-- ----------------------------
DROP TABLE IF EXISTS `ai_insight`;
CREATE TABLE `ai_insight` (
  `id_insight`    INT(11) NOT NULL AUTO_INCREMENT,
  `metode`        VARCHAR(20) NOT NULL DEFAULT 'topsis',
  `id_alternatif` INT(11) NULL,
  `konten`        TEXT NOT NULL,
  `sumber`        VARCHAR(20) NOT NULL DEFAULT 'template',
  `dibuat_pada`   DATETIME NOT NULL,
  PRIMARY KEY (`id_insight`),
  KEY `fk_aiinsight_alternatif` (`id_alternatif`),
  CONSTRAINT `fk_aiinsight_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Tabel: topsis_bobot_entropi  (INOVASI: pembobotan objektif metode Entropy)
-- Snapshot hasil pembobotan Entropy terakhir, digabung dengan bobot subjektif
-- Admin (lihat entropy.php). alpha = porsi bobot subjektif dalam penggabungan
-- (0 = sepenuhnya objektif/Entropy, 1 = sepenuhnya subjektif/Admin).
-- ----------------------------
DROP TABLE IF EXISTS `topsis_bobot_entropi`;
CREATE TABLE `topsis_bobot_entropi` (
  `id_kriteria`     INT(11) NOT NULL,
  `bobot_subjektif` DOUBLE NOT NULL DEFAULT 0,
  `bobot_entropi`   DOUBLE NOT NULL DEFAULT 0,
  `bobot_gabungan`  DOUBLE NOT NULL DEFAULT 0,
  `alpha`           DOUBLE NOT NULL DEFAULT 0.5,
  `dihitung_pada`   DATETIME NULL,
  `bobot_awal`      DOUBLE NULL,                         -- bobot resmi SEBELUM bobot gabungan diterapkan (untuk dipulihkan)
  `diterapkan`      TINYINT(1) NOT NULL DEFAULT 0,       -- 1 = bobot gabungan sedang dipakai sebagai bobot resmi
  PRIMARY KEY (`id_kriteria`),
  CONSTRAINT `fk_bobotentropi_kriteria` FOREIGN KEY (`id_kriteria`) REFERENCES `topsis_kriteria` (`id_kriteria`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------
-- Tabel: topsis_atribut_sensitif  (INOVASI: Audit Keadilan / fairness check)
-- PENTING: kolom di tabel ini TIDAK PERNAH dipakai sebagai input perhitungan
-- TOPSIS/SAW (lihat topsis.php, saw.php - keduanya hanya membaca topsis_penilaian).
-- Diisi opsional oleh Admin lewat menu Karyawan, semata untuk menguji keadilan
-- hasil keputusan di menu Audit Keadilan (fairness.php / audit-keadilan.php).
-- ----------------------------
DROP TABLE IF EXISTS `topsis_atribut_sensitif`;
CREATE TABLE `topsis_atribut_sensitif` (
  `id_alternatif`     INT(11) NOT NULL,
  `jenis_kelamin`     ENUM('L','P') NULL,
  `masa_kerja_tahun`  DOUBLE NULL,
  `shift`             ENUM('Pagi','Siang','Malam') NULL,
  PRIMARY KEY (`id_alternatif`),
  CONSTRAINT `fk_atributsensitif_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `topsis_atribut_sensitif` (`id_alternatif`,`jenis_kelamin`,`masa_kerja_tahun`,`shift`) VALUES
(1,'L',3.5,'Pagi'),
(2,'L',2.0,'Siang'),
(3,'P',4.0,'Pagi'),
(4,'P',1.0,'Malam'),
(5,'L',5.0,'Siang'),
(6,'L',0.5,'Malam'),
(7,'P',3.0,'Pagi'),
(8,'L',1.5,'Malam'),
(9,'P',2.5,'Siang'),
(10,'L',0.8,'Malam');

-- ----------------------------
-- Tabel: topsis_bobot_adil  (Fair-TOPSIS - mitigasi bias lewat bobot)
-- Snapshot bobot "adil" hasil modul Fair-TOPSIS (fair-topsis.php). bobot_awal menyimpan
-- bobot resmi SEBELUM diterapkan, sehingga bobot sebelumnya selalu bisa dipulihkan.
-- ----------------------------
DROP TABLE IF EXISTS `topsis_bobot_adil`;
CREATE TABLE `topsis_bobot_adil` (
  `id_kriteria`   INT(11) NOT NULL,
  `bobot_awal`    DOUBLE NOT NULL,
  `bobot_adil`    DOUBLE NOT NULL,
  `metode`        VARCHAR(20) NOT NULL DEFAULT 'proxy',
  `parameter`     TEXT NULL,
  `diterapkan`    TINYINT(1) NOT NULL DEFAULT 0,
  `dihitung_pada` DATETIME NULL,
  PRIMARY KEY (`id_kriteria`),
  CONSTRAINT `fk_bobotadil_kriteria` FOREIGN KEY (`id_kriteria`) REFERENCES `topsis_kriteria` (`id_kriteria`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
