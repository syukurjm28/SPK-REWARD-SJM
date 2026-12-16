# Petunjuk pemasangan (paket gabungan)

Dibangun di atas commit **3e1c616** ("Deskripsi perubahan", 16 Desember 13:32) repo `syukurjm28/SPK-REWARD-SJM`, lalu **digabung** (merge tiga arah)
dengan pekerjaan Fair-TOPSIS dan perbaikan. Semua perubahan di commit itu dipertahankan, termasuk "Audit lanjutan" (README bagian 13).
`ai.php` ikut karena ditambah nilai bawaan konfigurasi AI (lihat README bagian 14, butir 7).

## File yang ditimpa (sudah berisi gabungan versi Anda + perubahan baru)
README-PERUBAHAN.md ai.php db/spk-reward.sql header.php hibrida.php login.php operator.php pembobotan.php ubahpassword.php 
## File baru
PETUNJUK-PEMASANGAN.md README-FAIR-TOPSIS.md auth_lib.php benchmark-fair.php db/migrasi-fair-topsis.sql db/migrasi-perbaikan.sql fair-topsis.php fair_topsis.php tools/benchmark-fair-topsis.php tools/cek-password-legacy.php tools/migrasi-skema.php tools/test-fair-topsis.php tools/test-perbaikan.php  hasil-benchmark/*

## Cara 1 - salin file dari zip
Aman **hanya bila** proyek lokal Anda sama dengan commit 3e1c616 (jalankan `git log -1`; bila sudah ada commit lebih baru atau perubahan lokal pada file di atas, jangan menimpa;
pakai `git apply --3way paket-gabungan.patch` atau minta paket dibangun ulang). Salin isi zip ke folder proyek dengan struktur folder, timpa bila ditanya.

## Setelah menyalin
1. Database yang sudah dipakai: **jangan impor ulang**. Jalankan `php tools/migrasi-skema.php` (aman diulang).
2. Uji: `php tools/test-perbaikan.php` lalu `php tools/test-fair-topsis.php` (aman: keadaan tabel bobot dicadangkan dan dipulihkan).
3. Baca README-PERUBAHAN.md bagian 14.
