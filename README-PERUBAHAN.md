# Catatan Perubahan - SPK Reward Bonus (TOPSIS)

Dokumen ini merangkum dua permintaan yang dikerjakan terhadap proyek SPK Reward Bonus:

1. Database dibangun ulang dari nol dengan nama tabel disesuaikan metode yang dipakai.
2. Penambahan metode/Generative AI untuk melahirkan inovasi.

## 1. Apa yang salah di proyek lama?

Sebelum diubah, proyek ini punya beberapa masalah:

- Tabel database masih memakai prefix **`saw_`** (peninggalan versi lama yang memakai
  metode SAW), padahal perhitungan yang benar-benar berjalan di `topsis.php`,
  `execute-rangking.php`, dan judul di `login.php`/`header.php` semuanya **TOPSIS**.
- **Bug nyata**: `login.php` dan `operator.php` membutuhkan kolom `hak_akses` pada
  tabel admin, tapi kolom itu **tidak ada** di `db/legacy/old-saw-schema-1.sql` /
  `old-saw-schema-2.sql`. Kalau database lama diimpor apa adanya, login tidak akan
  pernah berhasil.
- `config.php` salah ketik nama database: `spk-rewad` (seharusnya `spk-reward`).
- Kolom hasil perhitungan (`nilai_utility`, `hasil_alternatif`, `ket_alternatif`)
  nyempil di tabel master `saw_alternatif`, bercampur antara data input karyawan
  dan hasil perhitungan metode tertentu.

## 2. Database baru: `db/spk-reward.sql`

Jalankan **hanya file ini** di phpMyAdmin/MySQL (bukan file di `db/legacy/`).
File ini sudah membuat database `spk-reward` dari nol, lengkap dengan data contoh
yang langsung bisa dipakai untuk mencoba sistem.

| Tabel | Isi | Alasan penamaan |
|---|---|---|
| `topsis_admin` | Akun pengguna (Admin/Pimpinan), **sudah ada kolom `hak_akses`** (bug lama diperbaiki) | Master data, dipakai metode utama TOPSIS |
| `topsis_kriteria` | Kriteria penilaian + bobot | sda |
| `topsis_sub_kriteria` | Skala penilaian 1-5 tiap kriteria | sda |
| `topsis_alternatif` | Master karyawan (hanya nama, tanpa kolom hasil apapun) | sda |
| `topsis_penilaian` | Nilai mentah tiap karyawan per kriteria (data input bersama, dipakai semua metode) | sda |
| `topsis_hasil` | Hasil akhir TOPSIS: D+, D-, nilai preferensi V, peringkat, keterangan | **Metode utama** |
| `saw_hasil` | Hasil akhir metode pembanding **SAW** (nilai utility, peringkat, keterangan) | **Metode pembanding** (inovasi) |
| `ai_insight` | Narasi analisis hasil yang dibuat oleh **Generative AI** (atau template cadangan) | Inovasi Gen AI |

Akun contoh setelah impor:

| Username | Password | Hak Akses |
|---|---|---|
| `admin` | `admin123` | Admin |
| `pimpinan` | `pimpinan123` | Pimpinan |

**Segera ganti password ini lewat menu "Ubah Password" setelah login pertama kali.**

Jangan lupa perbaiki kredensial di `config.php` ($db_user/$db_pass) bila MySQL Anda
memakai user/password selain `root` tanpa password.

## 3. Inovasi #1 - Metode pembanding: SAW

File baru `saw.php` menghitung metode **Simple Additive Weighting (SAW)** dari data
mentah yang **sama persis** dengan TOPSIS (`topsis_penilaian`), lalu disimpan ke
`saw_hasil`. Setiap kali tombol **"Eksekusi Perangkingan"** ditekan
(`execute-rangking.php`), kedua metode dihitung ulang sekaligus supaya selalu
sinkron.

Halaman baru **`perbandingan.php`** (menu sidebar "Perbandingan Metode")
menampilkan:
- Tabel sejajar peringkat & nilai TOPSIS vs SAW per karyawan.
- Grafik batang (memakai Chart.js yang sudah ada di `js/Chart.min.js`).
- **Korelasi peringkat Spearman** antara dua metode, sebagai indikator seberapa
  konsisten rekomendasi TOPSIS dibanding metode lain - ini penting untuk
  membuktikan validitas keputusan SPK (lazim dibahas di bab pengujian skripsi/TA).

## 4. Inovasi #2 - Generative AI

File baru `ai.php` memanggil Generative AI (Anthropic Claude atau OpenAI-compatible,
dikonfigurasi di `config.php`) untuk mengubah angka hasil TOPSIS/SAW menjadi narasi
analisis berbahasa Indonesia untuk Pimpinan - lengkap dengan catatan bila kedua
metode berbeda pendapat, dan saran tindak lanjut.

**Penting: fitur ini aman dicoba tanpa API key sama sekali.** Jika `AI_API_KEY`
kosong, atau panggilan API gagal/timeout, sistem otomatis memakai narasi berbasis
aturan (`ai_narasiTemplate()`) sehingga aplikasi tidak pernah rusak karena fitur AI.

Cara mengaktifkan AI sungguhan (opsional):

```bash
# di server (jangan tulis API key langsung di config.php)
export ANTHROPIC_API_KEY="sk-ant-..."
export AI_PROVIDER="anthropic"          # atau "openai"
export AI_MODEL="claude-sonnet-4-6"     # atau model OpenAI, mis. "gpt-4o-mini"
```

Halaman baru **`analisis-ai.php`** (menu sidebar "Analisis AI"):
- Tombol **"Buat Analisis Baru"** (khusus Admin) untuk memicu pembuatan narasi.
- Menampilkan analisis terakhir + riwayat analisis sebelumnya.
- Pimpinan bisa membaca hasilnya tanpa bisa memicu pembuatan baru (menghindari
  pemakaian kuota API oleh pihak yang tidak berwenang).

Narasi terakhir juga otomatis muncul sebagai bagian **"Catatan Analisis"** pada
laporan cetak gabungan (`laporan.php?kategori=gabungan`).

## 5. Inovasi #3 - Pembobotan hybrid Entropy + Analisis Sensitivitas

Ini inovasi tambahan untuk menjawab kelemahan metodologis yang umum jadi bahan
kritik penguji skripsi/TA pada SPK: **bobot kriteria yang murni subjektif**
(ditentukan Admin tanpa dasar statistik) dan **tidak diujinya ketahanan hasil**
terhadap perubahan bobot tersebut.

**`entropy.php`** menghitung bobot kriteria secara **objektif** memakai metode
**Entropy (Shannon)** dari sebaran nilai riil pada data penilaian: kriteria yang
nilainya seragam antar karyawan (kurang membedakan) otomatis diberi bobot kecil,
kriteria yang paling bervariasi (paling diskriminatif) diberi bobot besar. Bobot
objektif ini digabung dengan bobot subjektif Admin lewat rata-rata terbobot
(parameter `alpha`, bisa diatur lewat slider di halaman).

Halaman baru **`pembobotan.php`** (menu "Pembobotan Kriteria"):
- Slider untuk mengatur porsi bobot subjektif vs objektif (`alpha`).
- Tombol "Hitung Bobot Entropy" -> menampilkan tabel bobot subjektif, entropi,
  dan gabungan per kriteria, disimpan sebagai snapshot di `topsis_bobot_entropi`.
- Tombol "Terapkan Bobot Gabungan" (khusus Admin) -> mengganti `bobot_kriteria`
  di tabel `topsis_kriteria` dengan bobot gabungan, supaya langsung dipakai pada
  eksekusi perangkingan berikutnya.

Halaman baru **`sensitivitas.php`** (menu "Analisis Sensitivitas"):
- Untuk tiap kriteria, bobotnya disimulasikan naik/turun sebesar persentase
  tertentu (bisa dipilih: 10/20/30/50%), lalu TOPSIS dihitung ulang **murni di
  memori** (tidak mengubah data tersimpan) memakai fungsi baru
  `hitungTopsisData()` di `topsis.php` (hasil refactor dari `hitungTopsis()`
  agar logika perhitungan bisa dipakai ulang tanpa menyentuh database).
- Peringkat hasil simulasi dibandingkan dengan peringkat asli memakai korelasi
  Spearman (fungsi `spearmanRho()`, juga dipakai ulang oleh `perbandingan.php`),
  sehingga langsung terlihat **kriteria mana yang membuat hasil keputusan paling
  mudah berubah** jika bobotnya digeser - bagian ini biasanya dibutuhkan pada
  bab Pengujian/Validasi skripsi atau tugas akhir SPK.

## 6. Indikator penilaian per sub-kriteria (memudahkan pengisian data lapangan)

Sebelumnya tiap sub-kriteria (tingkat penilaian) hanya berupa label abstrak seperti
"Baik"/"Cukup" tanpa acuan yang jelas, sehingga penilai di lapangan bisa menilai
secara tidak konsisten (subjektif antar penilai). Sekarang tabel
`topsis_sub_kriteria` punya kolom baru **`indikator`** berisi rubrik konkret dan
terukur untuk tiap skor, misalnya untuk kriteria Kehadiran:

| Skor | Label | Indikator |
|---|---|---|
| 5 | Sangat Baik | Tingkat kehadiran 100% dalam periode penilaian; tidak pernah terlambat maupun pulang lebih awal tanpa izin. |
| 3 | Cukup | Tingkat kehadiran 90-94%; 2-3 kali terlambat atau izin tidak masuk kerja. |
| 1 | Sangat Kurang | Tingkat kehadiran di bawah 80%; sering tidak masuk kerja tanpa keterangan (alpa). |

Database baru sudah diisi indikator lengkap untuk semua 5 kriteria contoh (25 baris
sub-kriteria). Admin bisa menambah/mengubah indikator kapan saja di menu
**Sub Kriteria** (`subkriteria.php`, field baru "Indikator / keterangan penilaian").

Tiga tempat baru yang menampilkan indikator ini:
1. **Menu Sub Kriteria** - cuplikan indikator muncul di bawah tiap label tingkat.
2. **Menu Perangkingan** (form Tambah/Edit Penilaian) - ada bagian
   "Lihat panduan penilaian/indikator" yang bisa dibuka (expand) tepat di atas
   pilihan skor tiap kriteria, supaya penilai bisa mencocokkan kondisi nyata
   karyawan dengan indikator sebelum memilih skor.
3. **Halaman baru `panduan.php`** (menu "Panduan Penilaian", di grup Laporan) -
   dokumen cetak berisi seluruh kriteria, bobot, dan tabel skor+indikator,
   ditutup dengan **lembar penilaian kosong** (8 baris) yang bisa dicetak dan
   dibawa fisik ke lapangan untuk dicatat tangan, baru kemudian dimasukkan ke
   sistem. Ini menjawab langsung kebutuhan "memudahkan pengisian data real di
   lapangan" karena penilai tidak harus membawa komputer/HP saat observasi.

## 7. Ringkasan semua file yang diubah/ditambah

| File | Perubahan |
|---|---|
| `db/spk-reward.sql` | **Baru** - skema database dari nol (termasuk tabel `topsis_bobot_entropi`) |
| `db/legacy/*` | Dump lama dipindah ke sini sebagai arsip, jangan diimpor |
| `config.php` | Perbaikan typo nama DB, mode error PDO, konfigurasi AI |
| `topsis.php` | Query disesuaikan tabel baru; di-refactor jadi fungsi murni `hitungTopsisData()` + `ambilMatriksPenilaian()` + `spearmanRho()` yang dipakai ulang oleh fitur lain |
| `saw.php` | **Baru** - metode pembanding SAW |
| `ai.php` | **Baru** - modul Generative AI + fallback template |
| `entropy.php` | **Baru** - pembobotan hybrid Entropy + subjektif |
| `perbandingan.php` | **Baru** - halaman perbandingan TOPSIS vs SAW |
| `sensitivitas.php` | **Baru** - halaman analisis sensitivitas bobot kriteria |
| `pembobotan.php` | **Baru** - halaman pembobotan Entropy |
| `analisis-ai.php` | **Baru** - halaman analisis AI |
| `panduan.php` | **Baru** - panduan penilaian cetak (kriteria + indikator + lembar penilaian kosong) |
| `subkriteria.php` | Form & daftar kini menampilkan/mengelola kolom `indikator` |
| `simulasi.php` | **Baru** - simulator what-if (murni di memori, tidak menyimpan ke DB) |
| `fairness.php` | **Baru** - modul audit keadilan (disparate impact + korelasi Pearson) |
| `audit-keadilan.php` | **Baru** - halaman audit keadilan |
| `alternatif.php` | Form kini mengelola atribut opsional (jenis kelamin/masa kerja/shift) untuk audit keadilan |
| `profil-saya.php` | **Baru** - halaman "Hasil Saya" khusus akun Karyawan |
| `ai.php` | Ditambah jalur personal (`ai_analisisPersonal`, `ai_buatInsightPersonal`, dll), terpisah dari narasi umum |
| `header.php` | Peran baru 'Karyawan' dengan whitelist akses ketat + menu khusus |
| `login.php` | Opsi hak akses 'Karyawan' + simpan `id_alternatif` ke sesi |
| `operator.php` | Bisa membuat/mengelola akun Karyawan + tautan ke data karyawan |
| `laporan.php` | Ditambah penolakan eksplisit untuk akun Karyawan (data seluruh karyawan) |
| `ubahpassword.php` | Tombol kembali mengikuti `$spk_home` (beda untuk Karyawan vs Admin/Pimpinan) |
| `execute-rangking.php` | Kini menghitung TOPSIS **dan** SAW sekaligus |
| `laporan.php` | Menyertakan narasi AI di laporan gabungan; ditambah kategori `hibrida` |
| `hibrida.php`, `hibrida_lib.php` | **Bagian proyek asli, diperbaiki** - nama tabel disesuaikan skema baru, tabel hasil di-upgrade InnoDB/utf8mb4/FK, dihubungkan ke menu & laporan |
| `css/modern.css` | Ditambah kelas untuk tampilan Analisis Hibrida (`.flow`, `.hy-ctl`, `.kp`, `.k`, dll) |
| `header.php` | Menu sidebar baru: "Perbandingan Metode", "Analisis Sensitivitas", "Pembobotan Kriteria", "Analisis AI"; perbaikan `spk_av()` agar tidak bergantung ekstensi `mbstring` |
| `index.php`, `alternatif.php`, `kriteria.php`, `subkriteria.php`, `perangkingan.php`, `operator.php`, `login.php`, `ubahpassword.php` | Disesuaikan ke nama tabel/kolom baru; pola `insert ... values('',?)` diganti `insert (kolom) values(?)` agar kompatibel dengan MySQL/MariaDB strict mode |

## 8. Inovasi #5 - Simulasi What-If

Halaman baru **`simulasi.php`** (menu "Simulasi What-If") memungkinkan coba-coba
"bagaimana jika" tanpa menyentuh data resmi sama sekali:
- Pilih karyawan yang sudah ada (skornya otomatis diisi dari data asli sebagai
  titik awal), atau buat karyawan hipotetis baru dari nol.
- Ubah skor per kriteria lewat pilihan yang sama seperti form penilaian asli
  (lengkap dengan panduan indikator yang bisa dibuka).
- Klik "Simulasikan" -> langsung terlihat peringkat & kategori hasilnya di
  antara SEMUA karyawan lain (data mereka tetap pakai nilai asli), plus
  perbandingan "peringkat resmi sekarang -> peringkat hasil simulasi".

Secara teknis fitur ini 100% memakai fungsi murni `hitungTopsisData()` dari
`topsis.php` (hasil refactor sebelumnya) dengan matriks yang disisipi nilai
simulasi di memori - **tidak pernah ada query INSERT/UPDATE** ke tabel manapun,
sudah diverifikasi lewat pengujian (data resmi tetap sama persis sebelum &
sesudah simulasi dijalankan berkali-kali).

Nilai tambah: mengubah SPK dari sekadar "alat keputusan Admin" menjadi juga
**alat motivasi/pengembangan diri** - misalnya dipakai saat evaluasi kinerja
untuk menunjukkan ke karyawan "kalau kehadiran Anda naik ke kategori Baik,
peringkat Anda akan naik sekian posisi."

## 9. Inovasi #4 - Audit Keadilan (Fairness Check)

Menjawab kelemahan metodologis yang jarang dibahas di SPK pada umumnya: hasil
keputusan bisa saja "matematis benar" tapi ternyata berkorelasi dengan atribut
yang **bukan kriteria resmi** (jenis kelamin, shift, masa kerja).

Tabel baru `topsis_atribut_sensitif` menyimpan atribut tersebut secara
**terpisah dan opsional** - ditegaskan berkali-kali di kode & UI bahwa kolom ini
**tidak pernah dipakai dalam perhitungan TOPSIS/SAW** (`topsis.php`/`saw.php`
hanya membaca `topsis_penilaian`), semata untuk audit setelah hasil keluar.
Diisi lewat menu **Karyawan** (bagian baru "Atribut untuk Audit Keadilan",
boleh dikosongkan).

Modul baru **`fairness.php`** memakai dua metrik keadilan yang sudah mapan di
dunia nyata (bukan metrik buatan sendiri), dengan halaman tampilannya di
**`audit-keadilan.php`** (menu "Audit Keadilan"):

1. **Disparate Impact Ratio / "aturan empat-perlima"** - diadaptasi dari
   standar regulator ketenagakerjaan AS (EEOC) untuk mendeteksi dampak tidak
   setara (adverse impact) suatu keputusan seleksi: rasio tingkat "lolos"
   (Sangat Layak/Layak) kelompok terendah dibanding kelompok tertinggi; rasio
   di bawah 0,8 ditandai berpotensi bias. Dihitung untuk jenis kelamin & shift.
2. **Korelasi Pearson** antara masa kerja dan nilai preferensi V hasil TOPSIS
   (mendeteksi dominasi senioritas), plus **uji proxy**: korelasi masa kerja
   dengan nilai mentah TIAP kriteria (mendeteksi kriteria yang diam-diam
   "mewakili" senioritas, bukan murni kinerja).

Halaman ini selalu menampilkan disclaimer yang jelas: alat ini **bukan bukti
hukum** ada/tidaknya diskriminasi, hanya pemicu tinjauan lebih lanjut oleh HR -
penting secara etis karena menyentuh data sensitif ketenagakerjaan.

Data contoh yang disertakan sengaja dibuat bervariasi (bukan seragam), sehingga
saat pertama kali dicoba, fitur ini **langsung menunjukkan temuan nyata** (ada
kelompok yang ditandai berpotensi bias) - bagus untuk demo, bukan cuma "semua
aman" yang kurang meyakinkan.

## 10. Inovasi #2 - Transparansi Personal + AI Coaching

Fitur paling kompleks dari semua inovasi: **peran login baru "Karyawan"** yang
HANYA bisa melihat hasil penilaiannya sendiri, plus penjelasan personal dari AI
tentang kriteria mana yang perlu ditingkatkan. Ini mengubah SPK dari alat satu
arah (Admin/Pimpinan menilai) menjadi dua arah (karyawan juga bisa memahami dan
menindaklanjuti hasil penilaiannya) - sudut pandang *explainable HR analytics*
yang jarang dibahas di SPK pada umumnya.

**Perubahan skema:** `topsis_admin.hak_akses` ditambah nilai `'Karyawan'`, dan
kolom baru `id_alternatif` menghubungkan satu akun ke SATU baris karyawan
(NULL untuk akun Admin/Pimpinan). Akun contoh: `andi` / `karyawan123`,
terhubung ke karyawan "Andi Prasetyo".

**Keamanan - diuji paling ketat dari semua fitur** karena menyangkut data personal:
- `header.php` punya **whitelist** (bukan blacklist) khusus akun Karyawan: HANYA
  `profil-saya.php` dan `ubahpassword.php` yang boleh dibuka; URL lain apapun
  diarahkan paksa ke `profil-saya.php` di level server (bukan hanya disembunyikan
  dari menu).
- `laporan.php` dan semua halaman lain yang menampilkan data SELURUH karyawan
  (sebelumnya bisa diakses semua yang login) sekarang eksplisit menolak akun
  Karyawan - ditemukan lewat pengujian bahwa halaman yang tidak memakai
  `header.php` (seperti `laporan.php`) butuh pengecekan tersendiri, sudah diperbaiki.
- `panduan.php` sengaja tetap dibuka untuk Karyawan - isinya cuma rubrik kriteria
  (tanpa nama/skor siapapun), jadi transparan dan aman.
- `profil-saya.php` sendiri punya pengecekan berlapis (defense-in-depth): kalau
  diakses akun yang bukan Karyawan atau belum terhubung ke karyawan manapun,
  menampilkan pesan yang jelas lalu berhenti, tidak pernah membocorkan data.
- Sudah diuji: akun Karyawan dicoba membuka LinkedIn semua 14 halaman admin/analisis
  lain satu per satu, dan semuanya berhasil diblokir.

**`profil-saya.php`** (halaman utama, menu "Hasil Saya" untuk akun Karyawan)
menampilkan: peringkat & nilai preferensi V milik sendiri, status kelayakan,
posisi relatif (top X%), tabel skor per kriteria lengkap dengan indikator untuk
naik satu level, daftar "Prioritas Perbaikan" (kriteria yang paling berpengaruh
untuk ditingkatkan, diurutkan dari bobot kriteria dikali kekurangan skornya),
dan tombol "Buat Penjelasan Saya" yang memanggil AI untuk narasi personal.

**`ai.php`** ditambah jalur personal yang terpisah dari narasi umum untuk
Pimpinan: `ai_analisisPersonal()` (baca saja, TIDAK memicu hitung ulang TOPSIS
seluruh perusahaan - supaya karyawan membuka halamannya sendiri tidak berdampak
ke data resmi), `ai_buatInsightPersonal()` (memanggil AI atau fallback template,
disimpan ke `ai_insight` dengan `id_alternatif` terisi dan `metode='topsis-personal'`
supaya tidak tercampur dengan narasi umum). Prompt AI secara eksplisit diminta
tidak menyebut nama karyawan lain, menjaga privasi.

**`operator.php`** diperluas: Admin bisa membuat akun Karyawan dan memilih
karyawan mana yang dihubungkan lewat dropdown (otomatis muncul/sembunyi sesuai
hak akses yang dipilih). Mengubah hak akses akun dari Karyawan ke peran lain
otomatis melepas tautannya (sudah diuji).

## 11. Audit menyeluruh terhadap repo GitHub (`syukurjm28/SPK-REWARD-SJM`)

Atas permintaan pemilik proyek, dilakukan audit menyeluruh terhadap kode yang
sudah di-push ke GitHub, dengan `git clone` langsung dan dibandingkan baris per
baris terhadap seluruh fungsi yang ada. Ditemukan beberapa hal:

### a. `hibrida.php` & `hibrida_lib.php` - bagian proyek ASLI yang rusak & terlupakan

Dua file ini **bukan buatan sesi ini** - sudah ada sejak awal proyek diunggah,
tapi tidak pernah saya sentuh karena tidak terhubung ke menu manapun (tidak
muncul saat telusuri alur `header.php`). Setelah dipelajari, ternyata ini
implementasi **paling canggih** di seluruh proyek: menggabungkan 4 metode
(TOPSIS, SAW, WP, VIKOR) menjadi satu **konsensus peringkat** lewat metode
Borda, lengkap dengan:
- Uji kondisi VIKOR formal C1 (keunggulan memadai) & C2 (stabilitas keputusan),
  sesuai kriteria asli Opricovic & Tzeng.
- Uji ketahanan via simulasi Monte Carlo (bobot kriteria diacak berkali-kali,
  diukur seberapa sering peringkat #1 tetap sama).
- Kombinasi bobot pakar (subjektif) dan Entropi (objektif) yang bisa diatur.

Ini **rusak** karena masih memakai nama tabel dari SEBELUM skema disusun ulang
(`saw_kriteria`, `saw_alternatif`, `saw_alternatif_kriteria`) - akan langsung
menampilkan error fatal jika dibuka. Juga **tidak pernah terhubung** ke menu
navigasi mana pun, dan memakai ikon (`$ICO['lab']`) serta beberapa kelas CSS
(`.flow`, `.hy-ctl`, `.hy-s`, `.kp`, `.k`, `.rk`, `.sec-t`, dll) yang belum
pernah didefinisikan, sehingga tampilannya akan berantakan/tanpa gaya.

**Semua sudah diperbaiki:**
- Nama tabel disesuaikan ke skema baru (lihat bagian 2).
- Tabel hasilnya sendiri (dulu `saw_hibrida`/`saw_hibrida_uji`, MyISAM/utf8 tanpa
  foreign key) diganti nama jadi `hibrida_hasil`/`hibrida_uji_vikor`, dinaikkan
  ke InnoDB + utf8mb4 + foreign key `ON DELETE CASCADE`, konsisten dengan semua
  tabel lain.
- Ikon `lab` ditambahkan ke `header.php`, dan menu **"Analisis Hibrida"**
  ditambahkan ke grup Analisis (bisa dibuka Admin & Pimpinan, aksi hitung ulang
  tetap khusus Admin - pembatasan ini sudah ada dari penulis aslinya).
- Kelas CSS yang hilang ditambahkan ke `css/modern.css`.
- `laporan.php` ditambah kategori `hibrida` (link "Lihat laporan" dari halaman
  ini sebelumnya mati karena kategori tidak dikenali) + ditambahkan ke dropdown
  "Laporan SPK" di menu.
- Sudah diuji penuh: impor skema, hitung konsensus sungguhan (hasil masuk akal -
  karyawan peringkat teratas konsisten dengan hasil TOPSIS biasa), simpan ke DB,
  render ulang, cetak laporan, dan pastikan akun Karyawan tetap terblokir.

### b. `config.php` kehilangan blok konfigurasi AI

Versi di GitHub tidak lagi memiliki `define('AI_PROVIDER', ...)` dkk - kemungkinan
tertimpa versi lama saat salin-tempel manual di suatu titik. Tanpa ini, `ai.php`
akan **fatal error** (constant tidak terdefinisi) begitu fitur AI dipanggil.
Sudah dikembalikan lengkap di `config.php` pada paket ini.

### c. File yang dihapus (sudah terkonfirmasi tidak dipakai di manapun)

Diverifikasi dengan `grep` menyeluruh ke semua file PHP sebelum dihapus - tidak
ada satu pun yang mereferensikannya:
- `data-spk-topsis.sql` (root) - data contoh lama untuk skema `saw_*`, sudah
  sepenuhnya digantikan data contoh bawaan `db/spk-reward.sql`, dan berbahaya
  bila tidak sengaja dijalankan (menimpa/menghapus tabel yang sudah tidak ada).
- `css/metro*.css`, `css/960*.css`, `css/unsemantic-grid-base.css` - kerangka
  UI lama (Metro UI, grid 960/unsemantic) yang sudah sepenuhnya digantikan
  `css/modern.css`.
- `js/metro.js`, `js/jquery.js`, `js/jquery.dataTables.min.js`, `js/Chart.js`,
  `js/Chart.bundle.js` (+ versi `.min.js` masing-masing) - jQuery, DataTables,
  dan duplikat Chart.js yang tidak dipakai (hanya `js/Chart.min.js` yang
  dipakai `perbandingan.php`, itu tetap dipertahankan).
- folder `fonts/` - font ikon khusus untuk Metro UI yang sudah dihapus di atas.
- folder `db/legacy/` - arsip skema lama; sudah terlihat pemilik proyek juga
  menghapusnya sendiri di repo GitHub, jadi diikuti di sini.

Total ukuran proyek berkurang dari ~5,6 MB menjadi ~1,4 MB.

### d. Narasi AI personal yang terpotong di tengah kalimat

Dilaporkan lewat tangkapan layar: narasi "Mengapa saya belum/sudah layak?" di
`profil-saya.php` kadang berhenti di tengah kalimat (mis. "...akan membawa tim
ke" lalu putus begitu saja). Penyebabnya `max_tokens` pada pemanggilan API
Anthropic/OpenAI di `ai.php` dipatok 500 - ternyata kurang untuk narasi personal
yang cukup rinci. Diperbaiki dua lapis:
- `max_tokens` dinaikkan ke 900 (jauh lebih longgar).
- Ditambahkan `ai_rapikanAkhirKalimat()`: jaring pengaman yang memotong balik
  ke akhir kalimat utuh terakhir (titik/seru/tanya) bila entah bagaimana masih
  terpotong, supaya TIDAK PERNAH lagi menampilkan kalimat menggantung.

**Dibiarkan (opsional, bukan keputusan final):** folder `fpdf181/` (~760 KB) -
pustaka FPDF pihak ketiga yang lengkap dan mandiri, saat ini memang tidak
dipakai (laporan dicetak lewat `window.print()` browser, bukan FPDF), tapi
berbeda dari file-file di atas, ini bukan kode usang yang membingungkan -
lebih ke pustaka siap pakai andai suatu saat ingin menambah fitur "unduh PDF
asli" (bukan cuma cetak browser). Silakan hapus sendiri bila tidak diperlukan.

## 12. Catatan pengujian

Seluruh perubahan di atas sudah diuji dengan PHP 8.3 + MariaDB sungguhan
(bukan hanya ditelusuri manual): impor skema, seluruh operasi CRUD, perhitungan
`hitungTopsis()`/`hitungSAW()`/`hitungDanSimpanEntropi()`/analisis sensitivitas,
pembuatan analisis AI (jalur template & personal), simulasi what-if (dipastikan
tidak menulis ke DB), audit keadilan, serta render semua halaman untuk peran
Admin, Pimpinan, **dan Karyawan** - semuanya berjalan tanpa error. Dari proses
ini juga ditemukan & diperbaiki beberapa bug/celah nyata:
1. Peninggalan proyek lama (lihat bagian 1): kolom `hak_akses` hilang, typo nama
   database, pola insert yang gagal di MySQL strict mode.
2. **Celah keamanan** yang ditemukan saat menambahkan peran Karyawan: `laporan.php`
   (menampilkan data seluruh karyawan) ternyata belum ikut terlindungi whitelist
   karena halaman itu tidak memakai `header.php` - sudah diperbaiki dan diuji
   ulang sampai akun Karyawan terbukti diblokir dari seluruh 14 halaman yang
   seharusnya tidak boleh diakses, dan hanya bisa membuka 3 halaman yang memang
   diizinkan (`profil-saya.php`, `ubahpassword.php`, `panduan.php`).
3. **Error impor database** (`db/spk-reward.sql`) yang dilaporkan pengguna di
   server sungguhan: `topsis_admin` sempat dibuat dengan foreign key yang
   merujuk ke `topsis_alternatif` SEBELUM tabel itu ada (mengandalkan
   `FOREIGN_KEY_CHECKS=0` untuk mengizinkan referensi maju). Ini berhasil di
   lingkungan pengujian awal, tapi ternyata **ditolak oleh sebagian versi/konfigurasi
   MySQL/MariaDB lain** dengan pesan "Referenced table ... not found in the data
   dictionary". Sudah diperbaiki tuntas: seluruh tabel di `db/spk-reward.sql`
   kini dibuat sesuai urutan ketergantungan foreign key (yang dirujuk selalu
   dibuat lebih dulu), TANPA mengandalkan trik referensi maju sama sekali.
   Diuji ulang dalam skenario paling ketat yang bisa disimulasikan (impor dengan
   `FOREIGN_KEY_CHECKS=1` dipaksa aktif sepanjang proses, tanpa baris `SET`
   apapun) dan berhasil sempurna.

Yang masih perlu Anda cek sendiri di lingkungan produksi:
- Korelasi Spearman di `perbandingan.php`/`sensitivitas.php` baru bermakna jika
  minimal 2 karyawan punya nilai lengkap.
- Integrasi Generative AI sungguhan (bukan mode template) memakai `curl` bawaan
  PHP; pastikan ekstensi `curl` aktif di `php.ini` bila ingin memakai API key asli.
- Tampilan (CSS/responsif) belum diuji visual lewat browser sungguhan dalam
  proses ini (pengujian dilakukan lewat command-line), jadi tetap cek tampilan
  di browser Anda.
