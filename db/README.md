# Database SPK Reward Bonus

| File | Kegunaan |
|---|---|
| `spk-reward-baru.sql` | Instalasi baru: skema + data contoh + akun Admin awal. Menghapus tabel `saw_*` yang ada. |
| `migrasi-dari-versi-lama.sql` | Memperbarui database lama tanpa menghilangkan data (backup dulu, jalankan sekali). |
| `arsip-lama/` | Dump 2018 dan data contoh lama. Sudah usang (tidak punya kolom `hak_akses`). |

Nama database harus sama dengan `dbname` di `config.php`.

```mermaid
erDiagram
  saw_kriteria ||--o{ saw_sub_kriteria : "punya tingkat"
  saw_kriteria ||--o{ saw_alternatif_kriteria : "dinilai"
  saw_alternatif ||--o{ saw_alternatif_kriteria : "memiliki nilai"
  saw_alternatif ||--o| saw_hibrida : "konsensus tersimpan"
  saw_admin { int id_admin PK  string username UK  enum hak_akses }
  saw_kriteria { int id_kriteria PK  double bobot_kriteria }
  saw_sub_kriteria { int id_sub_kriteria PK  int id_kriteria FK  double nilai_sub_kriteria }
  saw_alternatif { int id_alternatif PK  double hasil_alternatif  string ket_alternatif }
  saw_alternatif_kriteria { int id_alternatif PK_FK  int id_kriteria PK_FK  double nilai_alternatif_kriteria }
  saw_hibrida { int id_alternatif PK_FK  int peringkat  decimal vik_q }
  saw_hibrida_uji { tinyint id PK  int c1  int c2  text himpunan  text bobot }
```

Perubahan utama: InnoDB + utf8mb4 di semua tabel; kunci asing dengan hapus berantai
(tidak ada lagi data yatim); kolom `hak_akses` resmi masuk skema; kolom usang `nilai_utility`
dibuang; nilai bawaan pada kolom hasil agar aman di mode strict; `password` selebar 255 karakter;
tabel konsensus hibrida dan uji VIKOR menjadi bagian skema.
