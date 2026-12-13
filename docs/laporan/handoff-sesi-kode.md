# Serah Terima ke Sesi Kode

Berkas ini mencatat hal yang dibutuhkan sesi laporan dari sesi kode. Sesi
laporan tidak mengubah kode. Semua permintaan di bawah disusun agar Bab 5 dapat
diisi tanpa menjalankan ulang 60 eksekusi.

## 1. Yang sudah selesai dan tidak perlu diubah

| Butir | Bukti |
|---|---|
| `MenuValidationService` dan alur retry UC-02 | Commit `c1ba853`, 11 uji lulus |
| Riwayat multi-sesi UC-04 | Commit `f49f454`, 9 uji lulus |
| Matcher nama pangan varian D | `FoodNameMatcher` `a67caaf`, konfigurasi `74d114f`, data 58 butir `7bc3ac9`, tes dan docs `1b33d45`; tag final `f9d22a3` |
| Hasil empat varian matcher | Commit `1b33d45`, `docs/uji-matcher-bab3.md` |

## 2. Daftar permintaan (terpenuhi)

| No | Permintaan | Status | Bukti |
|---|---|---|---|
| M-01 | `MenuCard` mengirim status kepatuhan dari `is_compliant` dan `ccr_percent` | Selesai | Commit `0083b51` (`MenuCard.jsx`, `ComplianceBadge.jsx`) |
| M-02 | Perintah Artisan Fase 4 untuk 60 eksekusi beserta ekspor CSV/JSON sesuai `kontrak-ekspor-fase4.md` | Selesai | `app/Console/Commands/ExportFase4.php` (`72a15c8`, `f9d22a3`); ekspor di `storage/app/fase4/hasil-final/` |
| M-03 | Isi kolom `Keputusan` pada `docs/verifikasi-manual-kandidat.md` untuk tiga butir Bab 3 | Selesai | Commit `f9d22a3` (`docs/verifikasi-manual-kandidat.md`, `database/data/verifikasi-manual.php`) |
| M-04 | Pasang tag pembekuan pada Gate E yang mencakup `config/pencocokan.php` (`74d114f`), `FoodNameMatcher` (`a67caaf`), dan data 58 butir (`7bc3ac9`), lalu isi `f9d22a3` | Selesai | Tag `freeze-uji-p2` pada commit `f9d22a3` (commit `9f9b9eb`) |
| M-05 | Catat tanggal dan jam mulai 60 eksekusi pada `docs/catatan-implementasi.md` | Selesai | Commit `38e957d` (13 Desember 2026 pukul 18:14 WIB) |
| M-06 | Dataset profil P01–P20 diekstrak sendiri oleh sesi kode dari Lampiran B Tabel B-1 | Selesai | Commit `669407b` (`database/data/profil-uji-p01-p20.csv`) |

## 3. Aturan yang tidak boleh berubah setelah eksekusi dimulai

1. `system_instruction`, skema JSON, kuota kandidat RAG, dan parameter Gemini
   (Tabel 5.2).
2. Daftar kata penghubung, sinonim, ambang 0,92/0,75, dan toleransi seri 0,02.
3. Definisi tiga metrik pada `5.4.1-metode-pengujian.md`.
4. Jumlah profil (20) dan jumlah kondisi (3). Eksekusi gagal dicatat dan tidak
   diganti dengan profil atau kondisi lain.

Bila salah satu harus diubah, hentikan eksekusi dan laporkan lebih dahulu agar
angka tidak bercampur antara dua versi aturan.
