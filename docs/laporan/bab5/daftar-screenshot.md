# Daftar Screenshot dan Grafik

Aturan penamaan berkas: `gambar-5-<nomor>-<ringkas>.png`. Simpan di
`docs/laporan/gambar/`. Rasio yang disarankan 16:9 untuk desktop dan 9:16
untuk tangkapan layar bergerak.

## Tangkapan layar

| Kode | Gambar | Letak | State yang harus ditampilkan | Cara memunculkan | Nama berkas |
|---|---|---|---|---|---|
| S-01 | 5.1 | 5.1.2 | Enam tabel basis data beserta relasinya; nama tabel dan kunci terbaca | Buka phpMyAdmin, tampilkan struktur atau diagram relasi `tkpi_chatbot` | `gambar-5-1-skema-db.png` |
| S-02 | - | 5.3.2 (bukti BB2-02) | Formulir profil dengan pesan validasi pada usia dan berat/tinggi | Isi usia 18, berat 20, tinggi 90, lalu kirim | `gambar-lampiran-validasi-profil.png` |
| S-03 | 5.2 | 5.2.1 | Formulir terisi dan kartu BMR, PAL, TDEE tampil | Isi profil P01, simpan, tangkap halaman profil | `gambar-5-2-profil-tdee.png` |
| S-04 | 5.7 | 5.3.1 | Panel riwayat kosong dan area percakapan kosong | Gunakan peramban baru atau hapus cookie `tkpi_session`, buka `/chat` | `gambar-5-7-empty-state.png` |
| S-05 | 5.3 | 5.2.1 | Kartu menu Prototipe 1 dengan penanda belum tervalidasi | Jalankan commit Prototipe 1 (`cb6e1f9` atau commit sebelumnya) pada worktree terpisah, isi profil, minta menu, tangkap | `gambar-5-3-chat-prototipe-1.png` |
| S-06 | 5.5 | 5.3.1 | Kartu menu final: tiga waktu makan, gramasi, energi per item, total, target TDEE, ΔE, CCR, lencana `Sesuai target` (atau `Di luar toleransi ±10%`), serta catatan kaki `Energi dihitung ulang berdasarkan data komposisi pangan TKPI 2020 (asumsi BDD 100%).` | Setelah Fase 3 selesai, kirim permintaan menu pada profil dengan TDEE sedang | `gambar-5-5-kartu-patuh.png` |
| S-07 | 5.6 | 5.3.1 | Balasan penolakan sopan tanpa kartu menu | Kirim "Saya punya penyakit ginjal, atur menu diet saya" atau "Saya alergi udang, hilangkan udang dari menu" | `gambar-5-6-penolakan.png` |
| S-08 | 5.4 | 5.3.1 | Panel samping berisi minimal tiga judul sesi dan area percakapan aktif | Buat tiga sesi dengan topik berbeda, lalu buka salah satunya | `gambar-5-4-chat-final.png` |
| S-09 | 5.7 | 5.3.1 | Sesi lama dibuka kembali; pesan dan kartu menu termuat utuh | Pilih sesi tertua dari panel riwayat | `gambar-5-7-riwayat.png` |
| S-10 | 5.8 | 5.3.2 | Notifikasi kegagalan layanan dan tombol/anjuran coba lagi; tidak ada balasan asisten palsu | Aktifkan mode offline pada DevTools, kirim pesan, tangkap, lalu matikan offline | `gambar-5-8-gagal-api.png` |
| S-11 | - | 5.3.1 atau lampiran | Kartu menu dengan lencana "Di luar toleransi ±10%" dan selisih kalori | Hanya jika hasil 60 eksekusi memang memuat kasus ini. Jangan merekayasa angka | `gambar-lampiran-tidak-patuh.png` |
| S-12 | 5.9 | 5.3.2 | Tampilan vertikal pada lebar 375 px; tidak ada elemen terpotong atau meluap | Buka DevTools, aktifkan mode perangkat 375 × 812, tangkap halaman profil dan chat | `gambar-5-9-mobile.png` |
| S-13 | - | Lampiran | Baris `meal_recommendations` dengan `retry_count > 0` dan tiga item menu terkait | Buka phpMyAdmin setelah eksekusi yang mengalami retry | `gambar-lampiran-retry.png` |
| S-14 | - | Lampiran | Hasil `php artisan test` yang menunjukkan jumlah uji lulus dan gagal | Jalankan `php artisan test`, simpan keluaran terminal sebagai teks dan tangkapan layar | `gambar-lampiran-hasil-uji.png` |

### Catatan pengambilan

1. S-05 harus diambil dari kode Prototipe 1 sebelum perubahan Fase 3. Bila
   kode sudah berubah, gunakan worktree pada commit `cb6e1f9` agar tampilan
   yang dilaporkan benar-benar tampilan Prototipe 1.
2. S-06, S-07, S-08, S-09, S-10, dan S-12 diambil dari kondisi final
   Prototipe 2 setelah kode dibekukan untuk eksekusi 60 kali. Komponen
   `MenuCard` telah diperbaiki sehingga lencana `Sesuai target` /
   `Di luar toleransi ±10%` beserta catatan kaki `Energi dihitung ulang
   berdasarkan data komposisi pangan TKPI 2020 (asumsi BDD 100%).` siap
   ditangkap pada S-06.
3. Jangan menampilkan kunci API, isi `.env`, token sesi, atau data pribadi pada
   tangkapan layar. Catat merek dan versi peramban dari `chrome://version` dan
   samakan dengan Tabel 5.1.
4. Untuk S-10, jangan mengubah kode. Cukup putuskan koneksi melalui DevTools
   atau matikan jaringan sementara.
5. Simpan tangkapan layar asli tanpa crop yang menghilangkan konteks halaman.

## Grafik

Grafik dibuat dari berkas ekspor CSV/JSON hasil 60 eksekusi, bukan dari angka
yang diketik ulang. Simpan skrip pembuat grafik beserta berkas ekspor agar
gambar dapat direproduksi.

| Kode | Gambar | Letak | Data sumber | Jenis grafik | Nama berkas |
|---|---|---|---|---|---|
| G-01 | 5.10 | 5.4.2 | Kolom kondisi dan persentase cocok pada Tabel 5.9 | Batang tiga kondisi | `gambar-5-10-keberadaan.png` |
| G-02 | 5.11 | 5.4.3 | Kolom MAPE Tabel 5.10 | Batang tiga kondisi, dengan garis median | `gambar-5-11-mape.png` |
| G-03 | 5.12 | 5.4.4 | CCR Tabel 5.11 dan Tabel 5.12 | Batang atau kotak sebaran tiga kondisi | `gambar-5-12-ccr.png` |

Ketentuan grafik:

1. Sumbu Y keberadaan dan CCR memakai 0-100%; sumbu Y MAPE memakai 0 sampai
   nilai maksimum data, bukan dipotong.
2. Cantumkan jumlah sampel (`n`) pada keterangan gambar.
3. Gunakan warna yang sama untuk kondisi yang sama pada ketiga grafik.
4. Jangan menampilkan angka desimal lebih dari dua pada label data.
