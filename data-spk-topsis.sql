-- Data contoh SPK Reward Bonus - Pabrik Plastik "Sukses Mandiri"
-- Jalankan di phpMyAdmin: pilih database spk-reward > tab SQL > Go

DELETE FROM saw_alternatif_kriteria;
DELETE FROM saw_sub_kriteria;
DELETE FROM saw_alternatif;
DELETE FROM saw_kriteria;

-- KRITERIA (total bobot = 1)
INSERT INTO saw_kriteria (id_kriteria, nama_kriteria, bobot_kriteria) VALUES
(1,'Kehadiran',0.25),
(2,'Kualitas Kerja',0.25),
(3,'Produktivitas',0.20),
(4,'Kedisiplinan',0.15),
(5,'Kerjasama',0.15);

-- SUB KRITERIA (skala 1-5 untuk setiap kriteria)
INSERT INTO saw_sub_kriteria (nama_sub_kriteria, nilai_sub_kriteria, id_kriteria) VALUES
('Sangat Baik',5,1),('Baik',4,1),('Cukup',3,1),('Kurang',2,1),('Sangat Kurang',1,1),
('Sangat Baik',5,2),('Baik',4,2),('Cukup',3,2),('Kurang',2,2),('Sangat Kurang',1,2),
('Sangat Baik',5,3),('Baik',4,3),('Cukup',3,3),('Kurang',2,3),('Sangat Kurang',1,3),
('Sangat Baik',5,4),('Baik',4,4),('Cukup',3,4),('Kurang',2,4),('Sangat Kurang',1,4),
('Sangat Baik',5,5),('Baik',4,5),('Cukup',3,5),('Kurang',2,5),('Sangat Kurang',1,5);

-- KARYAWAN (alternatif)
INSERT INTO saw_alternatif (id_alternatif, nama_alternatif) VALUES
(1,'Andi Prasetyo'),(2,'Budi Santoso'),(3,'Citra Lestari'),(4,'Dewi Anggraini'),(5,'Eko Wijaya'),
(6,'Fajar Nugroho'),(7,'Gita Permata'),(8,'Hendra Gunawan'),(9,'Indah Safitri'),(10,'Joko Susilo');

-- NILAI KARYAWAN PER KRITERIA (urutan: id_alternatif, id_kriteria, nilai)
INSERT INTO saw_alternatif_kriteria (id_alternatif, id_kriteria, nilai_alternatif_kriteria) VALUES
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
