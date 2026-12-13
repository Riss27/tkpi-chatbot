# Lampiran C Aturan Pencocokan Nama Pangan

Lampiran ini menyalin aturan pencocokan nama yang dipakai pada Kondisi 1 dan
Kondisi 2, sehingga prosedur pada Subbab 3.2.3 dan Subbab 5.4.1 dapat diperiksa
ulang. Sumber aturan adalah `config/pencocokan.php` dan
`app/Services/FoodNameMatcher.php`. Hash per komponen: konfigurasi `74d114f`,
matcher `a67caaf`, data 58 butir `7bc3ac9`, tes dan docs `1b33d45`. Tag
pembekuan dipasang pada Gate E sebagai `freeze-uji-p2` (`f9d22a3`). Daftar kata, sinonim,
dan ambang tidak boleh diubah setelah hasil P01-P20 dilihat.

## C.1 Tahapan pencocokan

1. Nama keluaran model diubah ke huruf kecil.
2. Teks setelah kata "untuk" dipotong, misalnya "minyak zaitun untuk olesan"
   menjadi "minyak zaitun".
3. Karakter selain huruf dan angka diganti spasi, lalu spasi berlebih
   dirapatkan.
4. Kata penghubung pada Tabel C.1 dibuang. Kata olahan tidak dibuang.
5. Sinonim pada Tabel C.2 diterapkan pada nama keluaran model, bukan pada nama
   TKPI. Frasa terpanjang dicocokkan lebih dahulu dan penggantian dilakukan per
   token agar tidak menempel dua kali.
6. Skor dihitung dengan cakupan token, yaitu jumlah token unik nama model yang
   muncul pada nama kandidat dibagi jumlah token unik nama model.
7. Status ditetapkan memakai Tabel C.3. Kandidat dengan selisih skor maksimal
   0,02 dianggap sama kuat dan diberi status verifikasi manual.

**Tabel C.1 Kata Penghubung yang Dibuang**

| No | Kata |
|---|---|
| 1 | dan |
| 2 | dengan |
| 3 | serta |
| 4 | atau |
| 5 | untuk |
| 6 | buah |

Kata olahan seperti `rebus`, `kukus`, `goreng`, `segar`, `mentah`, `bakar`,
`panggang`, dan `suwir` sengaja dipertahankan karena membedakan entri TKPI.
Contoh: "Telur ayam ras, rebus" bernilai 138 kkal per 100 g, sedangkan
"Telur ayam, dadar, masakan" bernilai 251 kkal per 100 g.

**Tabel C.2 Sinonim dan Penyeragaman Frasa**

| No | Kosakata keluaran model | Dipetakan ke kosakata TKPI |
|---|---|---|
| 1 | oatmeal | sereal |
| 2 | oat | sereal |
| 3 | havermout | sereal |
| 4 | nasi merah | nasi beras merah |
| 5 | tahu putih | tahu |
| 6 | susu rendah lemak | susu skim |
| 7 | susu sapi low fat | susu skim |
| 8 | susu low fat | susu skim |
| 9 | pisang | pisang ambon |
| 10 | daging ayam | ayam |
| 11 | ayam fillet | ayam |
| 12 | kacang kedelai | kedelai |

**Tabel C.3 Pemetaan Cakupan Token ke Status**

| Cakupan token | Status | Keterangan |
|---|---|---|
| 1,0 | Cocok | Memenuhi ambang 0,92 karena seluruh token kueri muncul; 11 dari 12 token bernilai 0,9167 sehingga belum memenuhi |
| 0,75 sampai < 0,92 | Kemungkinan cocok | Hanya mungkin pada kueri empat token atau lebih |
| < 0,75 | Tidak ditemukan | Tidak ada kandidat yang cukup mirip |
| Selisih ≤ 0,02 dari skor tertinggi | Verifikasi manual | Diputuskan dengan membaca nama dan kelompok pangan |

Karena cakupan bernilai diskret, kueri satu sampai tiga token hanya
menghasilkan skor 0; 0,3333; 0,5; 0,6667; atau 1,0. Kueri seperti itu tidak
pernah mencapai status kemungkinan cocok.

## C.2 Aturan kandidat seri

1. Bila skor tertinggi 1,0 dan beberapa kandidat memiliki skor sama, bentuk
   yang memuat `segar` atau `mentah` dipilih bila kandidatnya tunggal.
2. Bila preferensi itu tidak menghasilkan satu kandidat, butir diberi status
   verifikasi manual dan kandidat seri dicatat.
3. Bila skor tertinggi di bawah 1,0 dan ada lebih dari satu kandidat dalam
   toleransi 0,02, butir langsung berstatus verifikasi manual.

## C.3 Catatan pemakaian

1. Aturan ini hanya dipakai pada Kondisi 1 dan Kondisi 2. Kondisi 3 memakai
   `tkpi_food_id` sehingga tidak memerlukan pencocokan nama.
2. Keputusan verifikasi manual dicatat pada Tabel C.4 sebelum hasil 60 eksekusi
   dianalisis, lalu dimasukkan hanya ke MAPE sensitivitas.
3. Perbedaan hasil reproduksi terhadap Tabel 3.4 dijelaskan pada Bab 3 dan
   dirinci pada `docs/uji-matcher-bab3.md`. Pada 58 butir Tabel B-2, aturan ini
   menghasilkan 43 butir cocok (74,14%), 0 kemungkinan cocok, 12 tidak
   ditemukan, dan 3 verifikasi manual, sedangkan Tabel 3.4 mencatat 47, 3, 5,
   dan 3.

**Tabel C.4 Log Keputusan Verifikasi Manual**

Keputusan diisi lebih dahulu pada `docs/verifikasi-manual-kandidat.md`, lalu
disalin ke tabel ini sebelum angka Kondisi 1 dan 2 dihitung. Butir yang belum
diputuskan diperlakukan sebagai tidak ditemukan agar angka tidak bias.

| No | Profil | Nama pada keluaran model | Skor | Kandidat seri | Keputusan | `tkpi_food_id` dipilih | Alasan |
|---|---|---|---|---|---|---|---|
| 1 | P01 (Bab 3) | Dada ayam fillet | 1,00 | Ayam, daging, bagian dada, bakar; goreng; rebus | diterima | 11525 (`FP0120`) | Nama TKPI tidak membedakan bentuk potongan `fillet`; ketiga entri memuat token `dada` dan `ayam` |
| 2 | P03 (Bab 3) | Dada ayam | 1,00 | Ayam, daging, bagian dada, bakar; goreng; rebus | ditolak | - | Kueri tidak menyebut cara pengolahan; ketiga entri memuat token `dada` dan `ayam` |
| 3 | P05 (Bab 3) | Telur ayam rebus | 1,00 | Telur ayam ras, rebus; Telur ayam kampung, rebus | diterima | 11572 (`HP0022`) | Dua entri sama-sama `rebus`; kueri tidak menyebut ras atau kampung |

Catatan: pada 60 eksekusi final Bab 5, tercatat 30 butir pada Kondisi 1 dan
36 butir pada Kondisi 2 berstatus verifikasi manual (antara lain `Tempe goreng`,
`Telur ayam`, `Dada ayam`, `Telur ayam rebus`, `Daging ayam goreng`) yang
kolom `keputusan_manual`-nya masih kosong pada `items.csv`, sehingga seluruhnya
diperlakukan tidak masuk ke MAPE utama maupun MAPE sensitivitas sesuai aturan.
