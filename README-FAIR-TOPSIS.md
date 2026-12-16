# Fair-TOPSIS: dari audit keadilan menjadi mitigasi

Modul inovasi #6 untuk SPK Reward Bonus-TOPSIS. Menutup celah `audit-keadilan.php`
(hanya mendeteksi) dengan **menyesuaikan bobot kriteria secara terkendali** sehingga hasil TOPSIS
tidak lagi berkorelasi dengan atribut yang bukan kriteria resmi (jenis kelamin, shift, masa kerja).

## File

| File | Fungsi |
|---|---|
| `fair_topsis.php` | Pustaka inti (fungsi murni, tanpa DB): RNG ber-seed, TOPSIS cepat, ukuran bias, proxy-penalty, optimasi bobot, Pareto, uji permutasi, generator simulasi, benchmark |
| `fair-topsis.php` | Halaman untuk data riil: diagnosis, mitigasi, Pareto, simpan/terapkan/pulihkan bobot |
| `benchmark-fair.php` | Halaman simulasi dengan ground truth (skala kecil, di browser) |
| `tools/benchmark-fair-topsis.php` | Benchmark skala besar via CLI, menyimpan CSV (untuk artikel) |
| `tools/test-fair-topsis.php` | 33 uji otomatis (matematika, determinisme, sanity simulasi, data riil) |
| `tools/test-perbaikan.php` | 67 uji perbaikan (bobot Entropy tanpa drift & keadaan warisan, tumpukan Entropy+Fair, hash kata sandi, skema, referensi tabel & ikon) |
| `tools/migrasi-skema.php`, `db/migrasi-perbaikan.sql` | Migrasi skema idempoten untuk database lama |
| `tools/cek-password-legacy.php` | Daftar akun yang masih ber-hash MD5 |
| `auth_lib.php` | Hash/verifikasi kata sandi dan token CSRF |
| `db/migrasi-fair-topsis.sql` | Tabel `topsis_bobot_adil` untuk database yang sudah ada (database baru: sudah ada di `db/spk-reward.sql`) |
| `hasil-benchmark/` | Keluaran benchmark penuh (12 skenario x 100 replikasi, hold-out, seed 2026) |

## Pemasangan

1. `php tools/migrasi-skema.php` (idempoten; tidak menghapus data; membuat tabel `topsis_bobot_adil` sekaligus menyelaraskan skema lain - lihat bagian 14 di `README-PERUBAHAN.md`). Alternatif phpMyAdmin/MariaDB: `db/migrasi-perbaikan.sql`.
2. Salin file di atas ke folder proyek (menu "Fair-TOPSIS" dan "Benchmark Fair" sudah ditambahkan di `header.php`).
3. Uji: `php tools/test-fair-topsis.php` dan `php tools/test-perbaikan.php` (tambahkan `--no-db` pada yang pertama bila MySQL belum siap).

## Metode

Bobot dasar `w0` (bobot resmi saat ini). Normalisasi vektor TOPSIS tidak bergantung bobot, sehingga
`D+_i^2 = sum_j w_j^2 (rmax_j - r_ij)^2` dan `V_i = D-/(D+ + D-)` dihitung cepat dan **persis sama**
dengan `hitungTopsisData()` (diuji selisih < 1e-12).

**Ukuran bias.** Per atribut: kategorikal = selisih rata-rata *peringkat persentil* V antar kelompok
(maks - min); kontinu = |korelasi Spearman| dengan V. Bias gabungan = RMS antar atribut. Berbasis peringkat
agar mulus untuk optimasi dan tidak bergantung ambang kategori yang diskret.

**A. Proxy-penalty.** `s_j` = asosiasi terbesar kriteria j dengan suatu atribut; `w_j ~ w0_j * exp(-eta * s_j)`.

**B. Optimasi dua tujuan.** Minimalkan `J(w) = lambda * (1 - rho(w, w0)) + (1 - lambda) * Bias(w)`,
`rho` = Spearman terhadap peringkat dasar. Beberapa `lambda` menghasilkan kurva Pareto keadilan vs fidelitas.
Pencarian derivative-free ber-seed (acak terpusat + coordinate search).

Keduanya dibatasi `w_j in [w0_j(1-delta), w0_j(1+delta)]` (bawaan delta = 50%), jumlah = 1.
**Skor mentah karyawan dan atribut sensitif tidak pernah menjadi input V**; atribut hanya dipakai untuk memilih bobot.

**Uji permutasi.** p-value bias = proporsi 2.000 acakan label atribut yang menghasilkan bias >= teramati.
Valid pada sampel kecil, berbeda dengan aturan 4/5.

## Simulasi dengan ground truth

Data dibangkitkan dari kinerja sebenarnya `theta` (tak pernah dilihat metode):
`z_ij = a_j*theta_i + s_j*eps - beta*g_i*[j in Bg] + tau*tz_i*[j in Bt]`, lalu didiskretkan ke skala 1-5.
`beta` = bias pengukuran terhadap kelompok g=1 pada kriteria tertentu; `tau` = halo senioritas;
`gap` = perbedaan kinerja yang **sah** (untuk menguji over-koreksi); atribut `shift` sengaja netral (kontrol).
Metrik: Spearman terhadap `theta`, presisi top-30%, DI top-k, **gap equal-opportunity** (peluang terpilih di antara yang
benar-benar top, per kelompok), gap kelompok, |rho| senioritas. Evaluasi **hold-out**: bobot dipelajari di kohort A,
diuji di kohort B (tanpa ini metode optimasi diuntungkan karena menilai dirinya pada data latihnya).

## Hasil (n=100, hold-out, 100 replikasi, selisih berpasangan terhadap W0, mean +-CI95)

| Skenario | Metode | d rho vs kebenaran | d gap EO | d gap kelompok | d \|rho\| senioritas |
|---|---|---|---|---|---|
| Tanpa bias | FP | -0,003 +-0,001 | -0,002 +-0,012 | +0,001 | +0,001 |
| | FO | -0,012 +-0,003 | +0,003 +-0,015 | +0,002 | 0,000 |
| Bias kelompok beta=1 | ENT | -0,018 +-0,002 | +0,059 +-0,016 | +0,023 +-0,002 | +0,002 |
| | FP | **+0,025** +-0,003 | **-0,152** +-0,025 | **-0,057** +-0,006 | -0,001 |
| | FO | **+0,020** +-0,003 | **-0,152** +-0,026 | **-0,056** +-0,007 | -0,001 |
| Halo senioritas tau=0,5 | ENT | -0,013 +-0,002 | +0,002 | +0,004 | +0,054 +-0,007 |
| | FP | -0,004 +-0,002 | -0,001 | -0,001 | **-0,049** +-0,013 |
| | FO | -0,005 +-0,003 | +0,002 | -0,001 | **-0,040** +-0,011 |
| Gabungan beta=tau=0,5 | FP | +0,005 +-0,003 | -0,045 +-0,018 | -0,022 +-0,004 | -0,067 +-0,011 |
| | FO | +0,006 +-0,003 | -0,052 +-0,020 | -0,026 +-0,005 | -0,054 +-0,011 |
| Beda kinerja sah gap=0,5 | FP / FO | -0,003 / -0,012 | ~0 | **0,000** | ~0 |

Tabel lengkap (semua metode, n=30 dan n=100): `hasil-benchmark/hasil-benchmark-fair.md`; data mentah: `.csv`.

### Temuan

1. **Bias pengukuran pada kriteria tertentu dapat dikoreksi lewat bobot dan mitigasi justru *menaikkan* akurasi** terhadap kinerja sebenarnya (+0,02-0,025 rho), karena kriteria yang terkontaminasi diturunkan pengaruhnya.
2. **Bobot Entropy memperburuk bias.** Bias menambah varians kriteria sehingga Entropy menaikkan bobotnya: gap kelompok +0,023 (beta=1) dan korelasi senioritas +0,054 (halo). Temuan ini patut diuji pada data riil.
3. **Proxy-penalty setara atau lebih baik daripada optimasi** dan lebih murah pada n kecil; optimasi dipertahankan karena kurva Pareto transparan.
4. **Tanpa bias, biayanya kecil** (FP -0,003; FO -0,012 rho).

### Batasan (penting dilaporkan apa adanya)

- **Tidak mengoreksi perbedaan yang merata di semua kriteria** dan tidak dapat membedakan bias dari perbedaan kinerja yang sah (skenario beda-sah: gap tetap 0,138). Menurunkan bobot kriteria yang berkorelasi dengan atribut selalu perlu pembenaran substantif.
- **Efek menyusut pada sampel kecil**: pada n=30 perbaikan gap kelompok beta=1 sekitar -0,02 (vs -0,057 pada n=100) dan efek halo tidak signifikan. Data demo 10 karyawan hanya untuk demonstrasi.
- Hasil bergantung pada asumsi pembangkit data (bias aditif pada kriteria terpilih, skor ordinal 1-5, bias hanya pada satu atribut biner). Ini bukti perilaku metode, bukan bukti bahwa suatu perusahaan bias.
- Rasio DI (min/maks) pada sampel berhingga selalu condong < 1 walau tanpa bias (n=100 tanpa bias: ~0,79); karena itu dipakai uji permutasi.

## Dasar bukti untuk artikel (keputusan: andalkan benchmark simulasi)

Data riil pabrik hanya 10 karyawan dan sulit diperbesar, sehingga **bukti empiris artikel bersandar pada benchmark simulasi** (ground truth
diketahui, hold-out, 100 replikasi, seed tetap). Halaman `fair-topsis.php` pada data riil diposisikan sebagai **demonstrasi penerapan**, bukan
sebagai bukti: dengan n=10, hasil uji permutasi didominasi kebetulan dan efek mitigasi tidak dapat dibedakan dari derau.

Mereproduksi seluruh tabel hasil (hasil identik pada mesin 64-bit):

```
php tools/benchmark-fair-topsis.php --preset=paper --reps=100 --holdout=1 --seed=2026 --out=hasil-benchmark/hasil-benchmark-fair.csv
```

Pertanyaan riset: *Dapatkah pembobotan ulang terkendali memitigasi bias pengukuran pada TOPSIS tanpa mengorbankan akurasi, dan
kapan metode ini gagal?* Klaim yang didukung data: (i) pembobotan data-driven (Entropy) dapat memperkuat bias pengukuran; (ii) proxy-penalty
memulihkan peringkat yang lebih akurat dan adil bila bias terkonsentrasi pada kriteria tertentu; (iii) batasnya jelas (bias merata, perbedaan sah, n kecil).
Ancaman validitas yang perlu ditulis: data sintetis, bias bersifat aditif, satu atribut biner, dan tidak ada validasi pada data riil
(sebutkan sebagai keterbatasan). Langkah penguat berikutnya: variasi mekanisme bias (multiplikatif, antar-kriteria berkorelasi), lebih dari satu
atribut, dan validasi pada data riil bila kelak tersedia.

## Perbaikan pada kode lama (sudah diterapkan)

Tiga masalah yang ditemukan saat pengerjaan modul ini sudah diperbaiki; rincian dan hasil pengujian ada di bagian 14
`README-PERUBAHAN.md`:

- Bobot Entropy yang diterapkan tidak lagi menimpa bobot subjektif asli (ada penyimpanan bobot awal + tombol Pulihkan; Entropy dan Fair-TOPSIS bisa bertumpuk dan dilepas berurutan).
- Skema `topsis_admin` diselaraskan dengan kode (sumber warning `id_alternatif` di `login.php`; juga memperbaiki halaman Operator dan pembuatan akun Karyawan yang fatal error pada database hasil impor dump lama).
- Kata sandi memakai `password_hash()` (bcrypt) dengan peningkatan otomatis dari MD5 saat login.
