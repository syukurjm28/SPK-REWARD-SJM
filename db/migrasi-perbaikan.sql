-- =====================================================================
-- MIGRASI PERBAIKAN (padanan SQL dari tools/migrasi-skema.php) - untuk phpMyAdmin.
-- Khusus MariaDB (XAMPP/Laragon): memakai "IF [NOT] EXISTS". Pada MySQL 8 pakai
--   php tools/migrasi-skema.php   (versi idempoten yang berjalan di keduanya).
-- Aman dijalankan berulang; tidak menghapus data.
-- =====================================================================
USE `spk-reward`;

-- 1-3. topsis_admin: peran Karyawan, tautan ke karyawan, kolom password cukup untuk bcrypt/argon
ALTER TABLE `topsis_admin`
  MODIFY `hak_akses` ENUM('Admin','Pimpinan','Karyawan') NOT NULL DEFAULT 'Pimpinan',
  ADD COLUMN IF NOT EXISTS `id_alternatif` INT(11) NULL AFTER `hak_akses`,
  MODIFY `password` VARCHAR(255) NOT NULL;
ALTER TABLE `topsis_admin` DROP FOREIGN KEY IF EXISTS `fk_admin_alternatif`;
ALTER TABLE `topsis_admin`
  ADD CONSTRAINT `fk_admin_alternatif` FOREIGN KEY (`id_alternatif`) REFERENCES `topsis_alternatif` (`id_alternatif`) ON DELETE SET NULL;

-- 4. Bobot Entropy: simpan bobot resmi SEBELUM diterapkan agar bobot subjektif asli tidak hilang
ALTER TABLE `topsis_bobot_entropi`
  ADD COLUMN IF NOT EXISTS `bobot_awal` DOUBLE NULL,
  ADD COLUMN IF NOT EXISTS `diterapkan` TINYINT(1) NOT NULL DEFAULT 0;

-- 5. Fair-TOPSIS
CREATE TABLE IF NOT EXISTS `topsis_bobot_adil` (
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
