# Kerangka Bab 5

## 5 Pembangunan Prototipe dan Evaluasi

Bab ini menguraikan pembangunan prototipe rekomendasi menu dalam dua iterasi
berdasarkan hasil perancangan pada Bab 4, dilanjutkan dengan pengujian
black-box dan evaluasi rekomendasi pada tiga kondisi pembanding menggunakan 20
profil pengguna uji. Iterasi pertama menghasilkan purwarupa inti untuk menguji
keterhubungan sistem dan format keluaran. Iterasi kedua menyempurnakan
purwarupa tersebut dengan validasi deterministik, mekanisme percobaan ulang,
pengelolaan riwayat sesi, dan penanganan kesalahan. Hasil kedua iterasi
selanjutnya dievaluasi dengan tiga ukuran yang sama agar kontribusi setiap
komponen sistem dapat dipisahkan.

## Peta berkas

| Subbab | Berkas | Isi |
|---|---|---|
| 5.1 | `5.1-lingkungan-dan-data.md` | Lingkungan pembangunan, basis data, dan profil uji |
| 5.2 | `5.2-prototipe-1.md` | Implementasi, pengujian black-box, dan evaluasi Prototipe 1 |
| 5.3 | `5.3-prototipe-2.md` | Penyempurnaan dan pengujian menyeluruh Prototipe 2 |
| 5.4 | `5.4.1-metode-pengujian.md` | Protokol 60 eksekusi dan aturan pengukuran |
| 5.4.2-5.4.4 | `5.4-evaluasi-tiga-kondisi.md` | Hasil tiga metrik pada tiga kondisi |
| 5.5 | `5.5-pembahasan-dan-analisis.md` | Pembahasan, keterbatasan, dan catatan teknis |
| Lampiran | `daftar-screenshot.md` | Daftar tangkapan layar dan grafik |
| Kontrak ekspor | `kontrak-ekspor-fase4.md` | Kolom wajib pada berkas hasil 60 eksekusi |
| Bukti | `bukti/` | Log eksekusi uji otomatis dan rekap mentah |

## Indeks tabel

| Tabel | Isi | Letak | Status | Sumber angka |
|---|---|---|---|---|
| 5.1 | Lingkungan perangkat keras dan perangkat lunak | 5.1.1 | Terisi | `php -v`, `composer.lock`, `package.json`, `node_modules` |
| 5.2 | Konfigurasi Gemini dan parameter implementasi | 5.1.1 | Terisi | `GeminiService`, `config/rag.php`, catatan implementasi |
| 5.3 | Karakteristik 20 profil pengguna uji | 5.1.2 | Terisi dari Lampiran B | Lampiran B Tabel B-1 dan hitung ulang rumus |
| 5.4 | Pengujian black-box Prototipe 1 | 5.2.2 | Terisi | Log `testdox-20261213-1b33d45.txt` |
| 5.5 | Uji nyata Gemini pada tiga kelas TDEE | 5.2.3 | Terisi | `rekap-uji-nyata-20261213-000638.json` |
| 5.6 | Hasil hitung ulang energi Prototipe 1 | 5.2.3 | Terisi | `rekap-hitung-ulang-tkpi-20261213-001008.json` |
| 5.7 | Pengujian black-box menyeluruh Prototipe 2 | 5.3.2 | Terisi; dua baris belum ada bukti | Log `testdox-20261213-1b33d45.txt` |
| 5.8 | Protokol 60 eksekusi tiga kondisi | 5.4.1 | Terisi | Rancangan pengujian |
| 5.9 | Keberadaan pangan pada basis data | 5.4.2 | Terisi | `storage/app/fase4/hasil-final/ringkasan.json`, `runs.csv`, `items.csv` |
| 5.10 | Deviasi energi terhadap TKPI | 5.4.3 | Terisi | `storage/app/fase4/hasil-final/items.csv`, `runs.csv` |
| 5.11 | Rekapitulasi CCR tiga kondisi | 5.4.4 | Terisi | `storage/app/fase4/hasil-final/ringkasan.json`, `runs.csv` |
| 5.12 | Statistik percobaan ulang dan kepatuhan sistem usulan | 5.4.4 | Terisi | `storage/app/fase4/hasil-final/runs.csv` |
| 5.13 | Analisis dampak setiap komponen sistem | 5.5.1 | Terisi | Turunan Tabel 5.9-5.12 |

## Indeks gambar

| Gambar | Isi | Letak | Status |
|---|---|---|---|
| 5.1 | Skema enam tabel basis data pada MySQL | 5.1.2 | `[SCREENSHOT: S-01]` |
| 5.2 | Antarmuka formulir profil dan ringkasan TDEE Prototipe 1 | 5.2.1 | `[SCREENSHOT: S-03]` |
| 5.3 | Antarmuka chatbot dan kartu menu Prototipe 1 | 5.2.1 | `[SCREENSHOT: S-05]` |
| 5.4 | Antarmuka chatbot final dengan panel riwayat sesi | 5.3.1 | `[SCREENSHOT: S-08]` |
| 5.5 | Kartu menu dengan indikator kepatuhan dan selisih energi | 5.3.1 | `[SCREENSHOT: S-06]` |
| 5.6 | Penolakan sopan untuk topik di luar cakupan | 5.3.1 | `[SCREENSHOT: S-07]` |
| 5.7 | Riwayat sesi dan keadaan kosong | 5.3.1 | `[SCREENSHOT: S-09]` dan `[SCREENSHOT: S-04]` |
| 5.8 | Notifikasi kegagalan layanan Gemini | 5.3.2 | `[SCREENSHOT: S-10]` |
| 5.9 | Tampilan responsif pada layar bergerak | 5.3.2 | `[SCREENSHOT: S-12]` |
| 5.10 | Grafik keberadaan pangan tiga kondisi | 5.4.2 | Dibuat dari CSV/JSON hasil |
| 5.11 | Grafik deviasi energi tiga kondisi | 5.4.3 | Dibuat dari CSV/JSON hasil |
| 5.12 | Grafik CCR tiga kondisi | 5.4.4 | Dibuat dari CSV/JSON hasil |

## Aturan pengisian

1. Tabel 5.4 dan 5.7 hanya diisi dari log pengujian yang disimpan sebagai
   berkas, bukan dari ingatan atau dari hasil percobaan sementara.
2. Tabel 5.9-5.12 hanya diisi dari berkas ekspor Fase 4. Setiap angka pada
   narasi harus dapat ditelusuri ke baris pada berkas ekspor.
3. Tabel 5.13 adalah turunan, bukan pengukuran baru. Nilai "sebelum" dan
   "sesudah" harus sama dengan Tabel 5.9-5.12.
4. Bab 6 baru ditulis setelah Tabel 5.9-5.12 lengkap.
5. Semua persentase ditulis dengan dua angka desimal dan satuan yang konsisten
   (kkal, gram, persen).

## Ketergantungan antar subbab

| Subbab | Bergantung pada |
|---|---|
| 5.2.2 | Log uji Prototipe 1 pada commit `1b33d45` |
| 5.3.1 | Kode Fase 3 dan UC-04 selesai |
| 5.3.2 | Log uji Fase 3 |
| 5.4.2 | Ekspor hasil 60 eksekusi kolom keberadaan pangan |
| 5.4.3 | Ekspor hasil 60 eksekusi kolom energi klaim dan energi TKPI |
| 5.4.4 | Ekspor hasil 60 eksekusi kolom CCR dan `retry_count` |
| 5.5.1 | Tabel 5.9-5.12 |
| 5.5.2 | Tidak bergantung angka; dapat ditulis lebih awal |
| Bab 6 | Seluruh Bab 5 |
