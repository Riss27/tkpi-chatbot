# Berkas Kerja Laporan Skripsi

Folder ini berisi bahan tulis Bab 4 dan Bab 5. Setiap subbab disimpan sebagai
berkas Markdown terpisah agar dapat disalin ke Word tanpa membawa format lain.

## Aturan penulisan

1. Angka hasil pengujian hanya boleh berasal dari berkas bukti di
   `storage/app/private/bukti-prototipe-1/` atau dari berkas ekspor hasil
   pengujian Fase 4. Angka yang belum tersedia ditulis `[BELUM ADA DATA]`.
2. Keputusan yang belum ditetapkan dokumen maupun kode ditulis
   `[PERLU KEPUTUSAN]`, bukan diisi dengan tebakan.
3. Tempat tangkapan layar ditulis `[SCREENSHOT: kode]`. Daftar lengkapnya ada
   di `bab5/daftar-screenshot.md`.
4. Bab 6 tidak ditulis sebelum data 60 eksekusi lengkap.
5. Jangan mengubah `docs/catatan-implementasi.md` dari folder ini. Catatan itu
   diisi pada commit yang sama dengan kode yang memakainya.

## Berkas

| Berkas | Isi | Status |
|---|---|---|
| `bab4-revisi.md` | Revisi Bab 3 dan Bab 4, keputusan metodologis, Tabel 3.6 | Selesai untuk ditinjau |
| `bab5/00-kerangka-bab5.md` | Kerangka Bab 5, indeks Tabel 5.1-5.13 dan gambar | Selesai |
| `bab5/5.1-lingkungan-dan-data.md` | Subbab 5.1 beserta Tabel 5.1-5.3 | Terisi, kecuali versi peramban |
| `bab5/5.2-prototipe-1.md` | Subbab 5.2 beserta Tabel 5.4-5.6 | Selesai; Tabel 5.4 memakai log uji commit `1b33d45` |
| `bab5/5.3-prototipe-2.md` | Subbab 5.3 beserta Tabel 5.7 | Terisi; lencana kepatuhan di antarmuka belum selesai |
| `bab5/5.4.1-metode-pengujian.md` | Subbab 5.4.1, protokol 60 eksekusi | Terisi; K-01 dan K-04 sudah diputuskan |
| `bab5/5.4-evaluasi-tiga-kondisi.md` | Subbab 5.4.2-5.4.4 beserta Tabel 5.9-5.12 | Menunggu data |
| `bab5/5.5-pembahasan-dan-analisis.md` | Subbab 5.5 beserta Tabel 5.13 | 5.5.2 draf; 5.5.1 menunggu data |
| `bab5/daftar-screenshot.md` | Daftar tangkapan layar dan grafik | Selesai |
| `bab5/kontrak-ekspor-fase4.md` | Bentuk berkas ekspor 60 eksekusi | Selesai; menunggu perintah Fase 4 |
| `handoff-sesi-kode.md` | Daftar permintaan ke sesi kode | Selesai |
| `lampiran/C-aturan-pencocokan-nama.md` | Aturan pencocokan nama dan log keputusan manual | Terisi; Tabel C.4 kosong |

## Sumber yang dipakai

| Sumber | Kegunaan |
|---|---|
| `bab 1 sampai bab 6.pdf` (PDF 31-68) | Naskah Bab 4 yang disinkronkan |
| `bab 1 sampai bab 6.pdf` (PDF 69-71) | Kerangka Bab 5 yang sudah ada |
| `Skripsi Faris terbaru.pdf` (PDF 100) | Lampiran B, profil P01-P20 |
| `Skripsi Faris terbaru.pdf` (PDF 44-45) | Tabel 3.4 dan Tabel 3.5, metode pencocokan nama |
| `docs/catatan-implementasi.md` | Keputusan pembangunan Fase 0-2 |
| `storage/app/private/bukti-prototipe-1/rekap-uji-nyata-20261213-000638.json` | Tabel 5.5 |
| `storage/app/private/bukti-prototipe-1/rekap-hitung-ulang-tkpi-20261213-001008.json` | Tabel 5.6 |
| `database/data/tkpi_foods.csv` | Jumlah dan sebaran 200 pangan |
| `docs/uji-matcher-bab3.md` | Hasil empat varian matcher pada 58 butir Tabel B-2 |
| `docs/verifikasi-manual-kandidat.md` | Log keputusan butir berstatus verifikasi manual |
| `composer.lock`, `package.json`, `node_modules/*/package.json` | Versi perangkat lunak Tabel 5.1 |
| `docs/laporan/bukti/testdox-20261213-1b33d45.txt` | Hasil uji untuk Tabel 5.4 dan 5.7 |

## Urutan penulisan yang disarankan

1. Tempel revisi Bab 3 (B3-01..B3-04 dan Tabel 3.6) lalu `bab4-revisi.md` ke
   Bab 4. Perbarui nomor halaman setelah penempelan.
2. Tempel 5.1, 5.2, dan 5.3. Tabel 5.4 dan 5.7 sudah memakai log uji commit
   `1b33d45`.
3. Perbaiki `MenuCard` agar lencana kepatuhan memakai `is_compliant` hasil
   backend, lalu ambil tangkapan layar S-06 sampai S-12 dan isi baris BB2-09.
4. Jalankan 60 eksekusi melalui perintah Fase 4 (belum tersedia), lalu isi
   5.4.2-5.4.4 dan 5.5.1.
5. Bab 6 ditulis paling akhir.

## Status kesiapan

| Butir | Status | Catatan |
|---|---|---|
| Bab 4 revisi | Siap ditempel | R-01 sampai R-16 |
| Bab 3 revisi | Siap ditempel | B3-01 sampai B3-04; Tabel 3.6 sudah terisi |
| Algoritma pencocokan | Selesai | Varian D; hash `74d114f` (config), `a67caaf` (matcher), `7bc3ac9` (data), `1b33d45` (tes+docs); tag final `[HASH TAG FINAL]` |
| Tabel 3.6 | Terisi | 39/44/44/43 butir cocok untuk varian A-D, dari `docs/uji-matcher-bab3.md` |
| `docs/uji-matcher-bab3.md` | Ada | Rincian 12 butir tidak ditemukan dan 11 butir berbeda status |
| Keputusan verifikasi manual | Belum diisi | Tiga butir Bab 3 di `docs/verifikasi-manual-kandidat.md`; harus diputuskan sebelum angka Kondisi 1-2 dihitung |
| Lencana kepatuhan | Belum selesai | `MenuCard` masih `tentative = true` |
| Perintah 60 eksekusi | Belum ada | Fase 4 belum dibuat |
| Tabel 5.9-5.12 | Menunggu data | Jangan diisi sebelum ringkasan 60 eksekusi |
| Bab 6 | Belum ditulis | Menunggu Bab 5 lengkap |
