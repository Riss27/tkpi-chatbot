# Serah Terima ke Sesi Kode

Berkas ini mencatat hal yang dibutuhkan sesi laporan dari sesi kode. Sesi
laporan tidak mengubah kode. Semua permintaan di bawah disusun agar Bab 5 dapat
diisi tanpa menjalankan ulang 60 eksekusi.

## 1. Yang sudah selesai dan tidak perlu diubah

| Butir | Bukti |
|---|---|
| `MenuValidationService` dan alur retry UC-02 | Commit `c1ba853`, 11 uji lulus |
| Riwayat multi-sesi UC-04 | Commit `f49f454`, 9 uji lulus |
| Matcher nama pangan varian D | `FoodNameMatcher` `a67caaf`, konfigurasi `74d114f`, data 58 butir `7bc3ac9`, tes dan docs `1b33d45`; tag final `[HASH TAG FINAL]` |
| Hasil empat varian matcher | Commit `1b33d45`, `docs/uji-matcher-bab3.md` |

## 2. Yang masih diminta

| No | Permintaan | Alasan | Dampak bila tidak selesai |
|---|---|---|---|
| M-01 | `MenuCard` mengirim status kepatuhan dari `is_compliant` dan `ccr_percent`; dikerjakan setelah freeze, tidak sebelum 60 eksekusi | Lencana "Sesuai target" / "Di luar toleransi ±10%" belum pernah tampil | S-06, S-11, dan baris BB2-09 Tabel 5.7 tidak dapat diisi |
| M-02 | Perintah Artisan Fase 4 untuk 60 eksekusi beserta ekspor CSV/JSON sesuai `kontrak-ekspor-fase4.md` | Belum ada perintah di `app/Console` | Tabel 5.9-5.13 dan Bab 6 tidak dapat ditulis |
| M-03 | Isi kolom `Keputusan` pada `docs/verifikasi-manual-kandidat.md` untuk tiga butir Bab 3 | Status tiga butir menentukan `n` MAPE sensitivitas | MAPE sensitivitas tidak dapat dihitung |
| M-04 | Pasang tag pembekuan pada Gate E yang mencakup `config/pencocokan.php` (`74d114f`), `FoodNameMatcher` (`a67caaf`), dan data 58 butir (`7bc3ac9`), lalu isi `[HASH TAG FINAL]` | Tag belum ada; hash per komponen sudah tercatat | Angka Kondisi 1-2 tidak dapat dipertanggungjawabkan |
| M-05 | Catat tanggal dan jam mulai 60 eksekusi pada `docs/catatan-implementasi.md` | Menjadi rujukan waktu pada Bab 5 | Tidak ada penanda kapan data diambil |
| M-06 | Dataset profil P01–P20 diekstrak sendiri oleh sesi kode dari Lampiran B Tabel B-1; sesi laporan tidak menyediakan dataset | Dataset adalah tanggung jawab implementasi sesi kode | Profil salah atau tidak lengkap |

## 3. Aturan yang tidak boleh berubah setelah eksekusi dimulai

1. `system_instruction`, skema JSON, kuota kandidat RAG, dan parameter Gemini
   (Tabel 5.2).
2. Daftar kata penghubung, sinonim, ambang 0,92/0,75, dan toleransi seri 0,02.
3. Definisi tiga metrik pada `5.4.1-metode-pengujian.md`.
4. Jumlah profil (20) dan jumlah kondisi (3). Eksekusi gagal dicatat dan tidak
   diganti dengan profil atau kondisi lain.

Bila salah satu harus diubah, hentikan eksekusi dan laporkan lebih dahulu agar
angka tidak bercampur antara dua versi aturan.
