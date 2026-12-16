-- =====================================================================
-- MIGRASI: tabel untuk modul Fair-TOPSIS (fair-topsis.php)
-- Jalankan SEKALI di database `spk-reward` yang sudah ada (tidak menghapus data apa pun).
-- Database baru dari db/spk-reward.sql sudah memuat tabel ini.
-- =====================================================================
USE `spk-reward`;

-- Snapshot bobot "adil" hasil Fair-TOPSIS. bobot_awal menyimpan bobot resmi SEBELUM diterapkan
-- sehingga bobot subjektif asli selalu bisa dipulihkan (mencegah drift pada penerapan berulang).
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
