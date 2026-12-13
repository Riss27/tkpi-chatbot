# Kontrak Ekspor Hasil 60 Eksekusi (Fase 4)

Berkas ini menetapkan bentuk berkas ekspor yang dibutuhkan Bab 5. Tujuannya agar
perintah Fase 4 tidak perlu dijalankan ulang karena ada kolom yang kurang.
Nama kolom di bawah adalah usulan; yang mengikat adalah **isi** dan **satuannya**.

## 1. Berkas yang harus dihasilkan

| Berkas | Isi | Pemakaian |
|---|---|---|
| `runs.csv` | Satu baris per eksekusi (60 baris) | Tabel 5.9-5.12 |
| `items.csv` | Satu baris per butir pangan (panjang) | Tabel 5.9-5.10, Lampiran C |
| `runs.json` | Struktur lengkap termasuk `cek_manual` per butir | Arsip dan penelusuran |
| `responses/<run_id>.json` | Respons mentah Gemini per eksekusi, ditulis oleh command Fase 4 dari response body API, apa adanya | Audit; tidak diubah |
| `ringkasan.json` | Agregat siap salin ke tabel | Pemeriksaan silang |

`run_id` memakai pola `C<kondisi>-P<nn>`, misalnya `C1-P05`, `C3-P17`.

Parameter pembangkitan sama untuk ketiga kondisi: `temperature` 0,2,
`top_p` 0,95, `seed` 42, `max_output_tokens` 8192; `top_k` tidak diatur.
Yang berbeda antar kondisi hanya isi prompt (Bab 3, Subbab 3.2.1 dan 3.2.3):
Kondisi 3 memakai `response_schema`, Kondisi 1 dan 2 meminta JSON lewat
instruksi prompt.

Folder hasil pilot (uji coba perintah, jumlah eksekusi bebas) harus terpisah
dari folder hasil final (60 eksekusi penuh) — misalnya `hasil-pilot/` dan
`hasil-final/` di bawah folder ekspor yang dipakai command. Berkas di folder
pilot tidak masuk `ringkasan.json` final dan tidak dipakai mengisi
Tabel 5.9-5.12.

## 2. Kolom `runs.csv`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `run_id` | teks | `C1-P01` sampai `C3-P20` |
| `kondisi` | 1/2/3 | 1 = Gemini biasa, 2 = Gemini + TDEE, 3 = sistem usulan |
| `profile_id` | teks | `P01` sampai `P20` |
| `gender`, `age`, `weight_kg`, `height_cm`, `activity_level` | — | Dari Lampiran B |
| `pal_factor`, `bmr_kcal`, `tdee_kcal` | angka | Hasil `TdeeService`, dua desimal |
| `status` | teks | `berhasil` atau `gagal` |
| `error_type` | teks/null | Kategori: `config`, `jaringan`, `timeout`, `http_429`, `http_4xx` (4xx selain 429), `http_5xx`, `json_invalid`, `id_invalid_setelah_retry`, `ditolak`, `lain`. Kategori HTTP diturunkan dari `http_status` |
| `http_status` | angka/null | Kode status HTTP asli (mis. 200, 400, 429, 500); null bila tidak ada respons HTTP (`config`, `jaringan`, `timeout`) |
| `started_at`, `duration_ms` | waktu/angka | `duration_ms` juga dipakai untuk NFR-03 |
| `api_requests` | angka | Jumlah permintaan Gemini untuk eksekusi ini |
| `json_diselamatkan` | boolean | `true` bila JSON hanya dapat diurai setelah pagar markdown (``` / ```json) dibuang; `false` bila terurai langsung atau gagal (`json_invalid`) |
| `n_butir` | angka | `N` seluruh butir yang direkomendasikan |
| `n_cocok`, `n_kemungkinan`, `n_tidak_ditemukan`, `n_verifikasi_manual` | angka | Empat kategori Tabel 5.9 |
| `n_butir_terpetakan` | angka | Jumlah butir yang masuk hitung ulang energi: untuk Kondisi 1-2 hanya butir berstatus `cocok`; untuk Kondisi 3 semua butir |
| `e_total_klaim` | angka | Jumlah energi yang diklaim model |
| `e_total_tkpi` | angka | Jumlah energi hasil hitung ulang dari TKPI; untuk Kondisi 1-2 hanya dari butir terpetakan, untuk Kondisi 3 dari semua butir |
| `energy_diff` | angka | `e_total_tkpi - tdee_kcal` untuk Kondisi 3; klaim dikurangi TDEE untuk Kondisi 1-2 |
| `ccr_awal` | angka | CCR percobaan pertama sebelum retry; selalu terisi, sama dengan `ccr_akhir` bila tanpa retry |
| `ccr_akhir` | angka | CCR yang dilaporkan |
| `is_compliant` | boolean | `ccr_akhir >= 90` |
| `retry_id`, `retry_ccr`, `retry_total` | angka | `retry_total = retry_id + retry_ccr`; dihitung di service, tidak ada kolom DB baru |

Untuk eksekusi `gagal`, kolom butir dan energi boleh kosong. Eksekusi gagal
tetap ditulis satu baris, tidak dihapus dan tidak diganti.

## 3. Kolom `items.csv`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `run_id` | teks | Kunci ke `runs.csv` |
| `urutan` | angka | Urutan butir pada keluaran model |
| `meal_time` | teks | `pagi`, `siang`, `malam`, atau `null` bila tidak terbaca |
| `nama_model` | teks | Nama pangan persis seperti keluaran model; kosong untuk Kondisi 3 |
| `portion_gram` | angka | Porsi yang diklaim model |
| `energi_klaim_model` | angka | `estimated_energy_kcal` dari model; kosong bila tidak ada |
| `sumber_pemetaan` | teks | `id` (Kondisi 3) atau `nama` (Kondisi 1-2) |
| `tkpi_food_id`, `tkpi_code`, `food_name` | — | Kosong bila tidak ditemukan |
| `energi_tkpi_100g` | angka | `energy_kcal` entri TKPI |
| `energi_tkpi_butir` | angka | `(portion_gram / 100) × energi_tkpi_100g` |
| `skor_kemiripan` | angka | Empat desimal; kosong untuk Kondisi 3 |
| `status_pencocokan` | teks | `cocok`, `kemungkinan`, `tidak ditemukan`, `verifikasi manual` |
| `keputusan_manual` | teks/null | `diterima`, `ditolak`, atau null bila belum diputuskan; sebelum freeze hanya 3 kasus seri Bab 3 di `database/data/verifikasi-manual.php`, dan butir baru dari 60 run masuk CSV verifikasi dengan kolom `keputusan_manual` kosong; command Fase 4 tidak menebak |
| `ape_persen` | angka/null | `abs(energi_klaim - energi_tkpi) / energi_tkpi × 100`; kosong bila bukan `cocok` |

Butir berstatus verifikasi manual tetap ditulis. Nilainya hanya masuk MAPE bila
`keputusan_manual = diterima`.

## 4. Agregat `ringkasan.json`

Agregat dihitung dari `runs.csv` dan `items.csv`, bukan diketik ulang.

1. **Tabel 5.9 per kondisi.** Jumlah empat kategori dibagi jumlah `n_butir`,
   hanya dari eksekusi `berhasil`.
2. **Tabel 5.10 MAPE utama.** Rerata tertimbang butir:
   `MAPE = (Σ ape_persen) / n` untuk butir `status_pencocokan = cocok`.
   Median, minimum, dan maksimum dihitung **antarprofil** dari MAPE tiap profil.
   MAPE sensitivitas memakai himpunan yang sama ditambah butir
   `keputusan_manual = diterima`.
3. **Tabel 5.11 CCR.** Rerata, median, minimum, maksimum `ccr_akhir` antarprofil,
   jumlah `is_compliant`, dan jumlah eksekusi per kategori patuh/tidak patuh.
4. **Tabel 5.12 retry.** Jumlah eksekusi dengan `retry_id > 0`,
   `retry_ccr > 0`, keduanya, dan yang berakhir `gagal`. Untuk retry CCR,
   laporkan `ccr_awal` dan `ccr_akhir` berpasangan agar perubahan dapat dilihat.
5. **Kegagalan JSON per kondisi.** Jumlah eksekusi `json_invalid` dan jumlah
   `json_diselamatkan = true`, masing-masing per kondisi, beserta penyebutnya
   (20 profil). Aturan parser: urai JSON langsung; bila gagal, buang pagar
   markdown lalu urai ulang; bila tetap gagal, catat `json_invalid`.
   Respons mentah tetap disimpan di `responses/<run_id>.json`.

## 5. Pemeriksaan sebelum ekspor diserahkan

1. `runs.csv` berisi tepat 60 baris dengan 20 `profile_id` × 3 `kondisi`.
2. Setiap `run_id` pada `items.csv` ada di `runs.csv`.
3. Jumlah `n_cocok + n_kemungkinan + n_tidak_ditemukan + n_verifikasi_manual`
   sama dengan `n_butir` untuk setiap eksekusi berhasil.
4. `ccr_akhir` dapat dihitung ulang dari `e_total_tkpi` (Kondisi 3) atau
   `e_total_klaim` (Kondisi 1-2) dan `tdee_kcal`.
5. Tidak ada nama makanan, ID, atau angka yang diisi manual ke berkas ekspor.
