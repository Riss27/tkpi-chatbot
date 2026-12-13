# Uji Matcher Nama Pangan pada Data Pendahuluan Bab 3

Berkas ini menyimpan hasil pengujian `App\Services\FoodNameMatcher` terhadap 58 butir
Tabel B-2 (P01–P05) untuk empat varian pembanding. Angka di sini adalah hasil ukur, bukan
perkiraan.

- Sumber butir: `database/data/uji-pendahuluan-bab3.php` (58 butir, status menurut skripsi).
- Basis data: 200 pangan TKPI hasil kurasi (Lampiran A).
- Acuan skripsi: 47 cocok (81,03%), 3 kemungkinan cocok (5,17%), 5 tidak ditemukan (8,62%),
  3 verifikasi manual (5,17%) — Subbab 3.2.3.

## Hasil empat varian

| Varian | Dasar pembanding | Kata olahan | Cocok | Kemungkinan | Tidak ditemukan | Verifikasi |
|---|---|---|---|---|---|---|
| Skripsi (Bab 3) | — | — | 47 (81,03%) | 3 (5,17%) | 5 (8,62%) | 3 (5,17%) |
| A | rasio LCS karakter | dibuang | 39 (67,24%) | 1 (1,72%) | 18 (31,03%) | 0 (0,00%) |
| B | maks(LCS, cakupan token) | dibuang | 44 (75,86%) | 0 (0,00%) | 7 (12,07%) | 7 (12,07%) |
| C | cakupan token | dibuang | 44 (75,86%) | 0 (0,00%) | 7 (12,07%) | 7 (12,07%) |
| **D (dipakai)** | **cakupan token** | **dipertahankan** | **43 (74,14%)** | **0 (0,00%)** | **12 (20,69%)** | **3 (5,17%)** |

Varian D dipilih karena:

1. Jumlah verifikasi manualnya sama dengan skripsi (3 butir).
2. Kata olahan yang dipertahankan mencegah kesalahan entri: pada varian A/B/C,
   `Telur ayam rebus` cocok ke `Telur ayam, dadar, masakan` (251 kkal), bukan ke
   `Telur ayam ras, rebus` (138 kkal). Kesalahan ini akan menggeser deviasi energi
   (MAPE) Kondisi 1 dan 2 pada Bab 5.
3. Cakupan token tidak menghukum nama TKPI yang lebih panjang, misalnya
   `Nasi` vs `Nasi beras merah` atau `Wortel` vs `Wortel, segar`.

Selisih 6,89 poin terhadap Bab 3 tidak disetel. Penyebabnya diuraikan di bawah.

## Butir "tidak ditemukan" pada varian D (12 butir)

| Profil | Nama pada keluaran model | Skripsi | Skor | Kandidat terdekat | Sebab |
|---|---|---|---|---|---|
| P01 | Brokoli dan wortel | Cocok | 0,50 | Wortel, segar; Wortel, rebus; Brokoli, segar | Pangan komposit dua bahan; satu butir hanya boleh memetakan ke satu entri |
| P01 | Selada dan tomat | Tidak ditemukan | 0,50 | Tomat merah, segar | Komposit; `Selada` tidak ada di 200 pangan seed |
| P02 | Dada ayam tanpa kulit | Cocok | 0,50 | Ayam, daging, bagian dada, bakar/goreng/rebus | Token `tanpa`, `kulit` tidak dipakai pada nama TKPI |
| P02 | Kentang rebus | Verifikasi manual | 0,50 | Kentang, segar; Kentang, goreng; Kentang, kukus | Tidak ada entri kentang rebus di seed |
| P03 | Fillet ikan kakap | Tidak ditemukan | 0,67 | Ikan kakap merah, bakar | Token `fillet` tidak ada pada nama TKPI |
| P04 | Dada ayam panggang | Cocok | 0,67 | Ayam, daging, bagian dada, bakar/goreng/rebus | Token `panggang` tidak ada pada entri dada |
| P04 | Fillet ikan kakap | Tidak ditemukan | 0,67 | Ikan kakap merah, bakar | Sama dengan P03 |
| P04 | Kentang rebus | Verifikasi manual | 0,50 | Kentang, segar; Kentang, goreng; Kentang, kukus | Sama dengan P02 |
| P04 | Minyak wijen | Tidak ditemukan | 0,50 | Minyak kelapa; Minyak kelapa sawit; Minyak zaitun | Minyak wijen tidak ada di 200 pangan seed |
| P05 | Dada ayam suwir | Cocok | 0,67 | Ayam, daging, bagian dada, bakar/goreng/rebus | Token `suwir` tidak ada pada nama TKPI |
| P05 | Minyak wijen | Tidak ditemukan | 0,50 | Minyak kelapa; Minyak kelapa sawit; Minyak zaitun | Sama dengan P04 |
| P05 | Fillet ikan dori panggang | Kemungkinan cocok | 0,50 | Ikan dori | Kueri 4 token (`fillet`, `ikan`, `dori`, `panggang`) vs nama TKPI 2 token |

### Perbandingan dengan 5 butir pada skripsi

Lima butir yang sama: `Selada dan tomat`, `Fillet ikan kakap` (P03 dan P04), dan
`Minyak wijen` (P04 dan P05). Dua di antaranya memang tidak ada di 200 pangan seed
(minyak wijen), satu berupa pangan komposit, dan dua berbeda bentuk penamaan.

Tujuh butir tambahan pada matcher berasal dari satu sebab utama: kata olahan atau bentuk
potongan pada keluaran model tidak dipakai pada nama TKPI (`tanpa kulit`, `panggang`,
`suwir`, `rebus`, `fillet`, `panggang`). Skripsi menilai ketujuhnya "cocok" atau
"verifikasi manual", padahal secara tekstual nama tersebut tidak seragam.

## Kasus verifikasi manual pada varian D (3 butir)

| Profil | Nama | Skor | Kandidat sama kuat | Skripsi |
|---|---|---|---|---|
| P01 | Dada ayam fillet | 1,00 | Ayam, daging, bagian dada, bakar / goreng / rebus | Cocok |
| P03 | Dada ayam | 1,00 | Ayam, daging, bagian dada, bakar / goreng / rebus | Verifikasi manual |
| P05 | Telur ayam rebus | 1,00 | Telur ayam ras, rebus; Telur ayam kampung, rebus | Cocok |

Daftar keputusan manual untuk ketiga butir (dan butir serupa pada P01–P20) disimpan di
`docs/verifikasi-manual-kandidat.md`.

## Butir yang statusnya berbeda dari skripsi (11 butir)

| Profil | Nama | Skripsi | Matcher D | Skor |
|---|---|---|---|---|
| P01 | Dada ayam fillet | Cocok | Verifikasi manual | 1,00 |
| P01 | Brokoli dan wortel | Cocok | Tidak ditemukan | 0,50 |
| P02 | Dada ayam tanpa kulit | Cocok | Tidak ditemukan | 0,50 |
| P02 | Ikan kakap | Kemungkinan cocok | Cocok | 1,00 |
| P02 | Kentang rebus | Verifikasi manual | Tidak ditemukan | 0,50 |
| P04 | Dada ayam panggang | Cocok | Tidak ditemukan | 0,67 |
| P04 | Kentang rebus | Verifikasi manual | Tidak ditemukan | 0,50 |
| P05 | Dada ayam suwir | Cocok | Tidak ditemukan | 0,67 |
| P05 | Telur ayam rebus | Cocok | Verifikasi manual | 1,00 |
| P05 | Fillet ikan dori panggang | Kemungkinan cocok | Tidak ditemukan | 0,50 |
| P05 | Susu rendah lemak (untuk kentang tumbuk) | Kemungkinan cocok | Cocok | 1,00 |

## Mengapa 81,03% tidak dapat direproduksi deterministik

Tiga pasangan butir berikut membuktikan status pada Bab 3 bergantung pada penilaian
manual, bukan pada fungsi string:

1. `Dada ayam` (P03) berstatus **verifikasi manual**, sedangkan `Dada ayam fillet`,
   `Dada ayam tanpa kulit`, `Dada ayam panggang`, `Dada ayam suwir`, dan `Dada ayam bakar`
   berstatus **cocok**. Setelah penyeragaman, keenamnya menunjuk entri yang sama
   (`Ayam, daging, bagian dada, bakar`).
2. `Kentang` (P01) berstatus **cocok**, sedangkan `Kentang rebus` (P02, P04) berstatus
   **verifikasi manual**.
3. `Brokoli dan wortel` berstatus **cocok**, sedangkan `Selada dan tomat` berstatus
   **tidak ditemukan**, padahal keduanya pangan komposit dengan pola sama.

Tidak ada aturan normalisasi yang dapat memberi dua status berbeda untuk string yang
identik setelah normalisasi. Karena itu hasil matcher dilaporkan apa adanya pada 74,14%.

## Pembekuan

`config/pencocokan.php`, `app/Services/FoodNameMatcher.php`, dan
`database/data/uji-pendahuluan-bab3.php` dibekukan bersama tag `freeze-uji-p2`.
Setelah hasil P01–P20 dilihat, daftar kata, sinonim, dan ambang tidak boleh diubah.
`tests/Feature/FoodNameMatcherTest.php` mengunci angka 43 butir cocok agar perubahan
yang tidak disengaja langsung gagal.
