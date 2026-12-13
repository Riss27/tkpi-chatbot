# Catatan Implementasi

Berkas ini mencatat setiap keputusan pembangunan yang **tidak dirinci secara eksplisit**
di Bab 4, serta setiap penyimpangan dari dokumen skripsi. Tujuannya agar subbab 5.1
(Pembahasan) dapat menjelaskan sistem yang benar-benar dibangun, bukan yang diasumsikan
saat perancangan.

**Aturan pencatatan:** setiap parameter baru atau penyimpangan wajib ditambahkan pada
commit yang sama dengan kode yang memakainya. Jangan menumpuk catatan di akhir.

## Format

| Kolom | Isi |
|---|---|
| Tanggal | Tanggal commit |
| Fase | Fase pengerjaan proyek |
| Keputusan / Parameter | Nilai atau perilaku yang dipilih |
| Alasan | Dasar pemilihan |
| Rujukan Bab 4 | Bagian dokumen yang mendekati, atau "tidak dirinci" |
| Status | Tetap / Akan diubah di Prototipe 2 |

## Catatan

| Tanggal | Fase | Keputusan / Parameter | Alasan | Rujukan Bab 4 | Status |
|---|---|---|---|---|---|
| 2026-12-12 | 0 | `GEMINI_API_KEY` dibaca lewat `env('GEMINI_API_KEY')` di `config/services.php` | Kunci tidak boleh ada di kode dan tidak boleh terekspos ke frontend | NFR-02 | Tetap |
| 2026-12-12 | 0 | Nama service: `TdeeService`, `RagService`, `GeminiService`, `MenuValidationService` | Mengikuti penamaan pada rancangan arsitektur | 4.7 | Tetap |
| 2026-12-12 | 1 | Kolom gizi makro (`protein_g`, `lemak_g`, `karbohidrat_g`), `sumber`, dan `catatan` dari CSV sumber dibuang | Tabel `tkpi_foods` hanya butuh 8 kolom; sistem hanya menghitung energi | Tabel 4.9 | Tetap |
| 2026-12-12 | 1 | Nama kelompok `Gula, Sirup dan Konfeksio` diperbaiki menjadi `Gula, Sirup dan Konfeksi` | Typo pada data sumber; TKPI memiliki 12 kelompok resmi | Tabel 4.9 | Tetap |
| 2026-12-12 | 1 | `protected $table = 'tkpi_foods'` ditulis eksplisit pada model `TkpiFood` | Penebakan otomatis Eloquent menghasilkan `tkpi_food` sehingga seeder gagal | tidak dirinci | Tetap |
| 2026-12-12 | 1 | Tabel bawaan `users`, `sessions`, `cache`, `jobs` tetap dipertahankan | Bagian dari skeleton Laravel dan dipakai driver session/cache | tidak dirinci | Tetap |
| 2026-12-13 | 2 | Kuota kandidat RAG per komponen: karbo 14, protein hewani 18, protein nabati 8, sayur 11, buah 8, pelengkap 6 (total 65) | Titik tengah setiap rentang Tabel 4.15; total 65 berada dalam batas 50-80 | Tabel 4.15, SR-07 | Tetap |
| 2026-12-13 | 2 | Batas energi per 100 g hanya diterapkan pada komponen karbohidrat (Serealia + Umbi) | Bab 4.4.1 memberi contoh batas pada Serealia/Umbi saja; menerapkan ke semua kelompok akan menghapus minyak dan daging olahan | 4.4.1 | Tetap |
| 2026-12-13 | 2 | Batas energi: TDEE < 2000 → ≤200 kkal/100 g; 2000 ≤ TDEE ≤ 3000 → ≤350; TDEE > 3000 → tanpa batas | Menerjemahkan arah 4.4.1 (rendah-sedang vs padat energi). Batas inklusif/eksklusif tidak disebut Bab 4, sehingga ditetapkan di sini | 4.4.1 (tanpa angka) | Tetap |
| 2026-12-13 | 2 | Pembagi kelas TDEE memakai nilai `tdee_kcal`, bukan `activity_level` | Nilai TDEE adalah variabel yang benar-benar dibandingkan dalam CCR | tidak dirinci | Tetap |
| 2026-12-13 | 2 | Fallback RAG: bila hasil satu komponen di bawah kuota setelah filter, ulangi komponen itu tanpa batas energi; bila total < 50, tambah acak dari sisa pool | Kuota Tabel 4.15 harus tetap terpenuhi agar rentang 50-80 kandidat tidak dilanggar | Tabel 4.15 | Tetap |
| 2026-12-13 | 2 | Sliding window riwayat percakapan = 8 pesan terakhir sebelum pesan terbaru; pesan terbaru dikirim sebagai blok terpisah | Titik tengah rentang 6-10; memisahkan pesan terbaru mencegah duplikasi | SR-10, NFR-03, 4.5.1 | Tetap |
| 2026-12-13 | 2 | `tkpi_food_id` yang dikirim ke Gemini dan dikembalikan model adalah `tkpi_foods.id` (BIGINT), bukan `tkpi_code` | `responseSchema` menuntut INTEGER; konsisten dengan rancangan skema JSON | 4.5.1, Tabel 4.17 | Tetap |
| 2026-12-13 | 2 | `calculated_energy_kcal` diisi sama dengan `llm_claimed_energy_kcal` pada Prototipe 1 | Prototipe 1 belum melakukan hitung ulang TKPI; kolom audit sudah diisi sejak awal | 1.5, 3 Tahap 5 | Diubah di Prototipe 2 |
| 2026-12-13 | 2 | `total_energy_kcal`, `energy_diff_kcal`, `ccr_percent`, `is_compliant` diisi dari jumlah estimasi LLM; `retry_count = 0` | Sama seperti di atas; nilainya indikatif dan diberi label "belum tervalidasi" di UI | 1.5 | Diubah di Prototipe 2 |
| 2026-12-13 | 2 | Tidak ada pengecekan `tkpi_food_id` terhadap tabel `tkpi_foods` sebelum simpan; ID fiktif ditolak oleh foreign key, transaksi di-rollback, kejadian dicatat ke log | Pengecekan ID adalah bagian validasi Prototipe 2; kegagalan FK pada Prototipe 1 menjadi temuan yang mendasari perbaikan | 1.5, 3 Tahap 8, NFR-04 | Diubah di Prototipe 2 |
| 2026-12-13 | 2 | `Log::warning` saat penyimpanan gagal memuat daftar `tkpi_food_id`, jumlah ID total, dan jumlah ID tidak dikenal | Angka ini menjadi bahan persentase "ID tidak dikenal" pada Bab 5 | tidak dirinci | Diubah di Prototipe 2 |
| 2026-12-13 | 2 | Token sesi anonim berupa UUID disimpan di Laravel Session dan cookie `tkpi_session` (httpOnly, sameSite lax, 1 tahun) | Sistem tanpa autentikasi; profil perlu diikat ke satu browser | tidak dirinci | Tetap |
| 2026-12-13 | 2 | Tidak ada auto-retry pada Prototipe 1 (baik kegagalan API maupun ID tidak valid) | Prototipe 1 hanya menguji keterhubungan komponen dan format keluaran | 3 Tahap 5 | Diubah di Prototipe 2 |
| 2026-12-13 | 2 | UC-03 (pertanyaan lanjutan/variasi menu) dan UC-04 (riwayat sesi) tidak termasuk Fase 2 | Keduanya bergantung pada validasi dan riwayat yang baru dibangun pada Prototipe 2 | 1.5, 3 Tahap 5 | Dikerjakan pada Fase 3 (Prototipe 2) |
| 2026-12-13 | 2 | Permintaan dan respons mentah Gemini disimpan ke `storage/app/private/bukti-prototipe-1/` tanpa header, sehingga API key tidak ikut tersimpan | Bukti keterhubungan sistem dan format keluaran untuk Bab 5 | 3 Tahap 6 | Tetap |
| 2026-12-13 | 2 | Empat nilai sementara Prototipe 1 dan semua penanganan galat diuji dengan `Http::fake`; uji nyata ke Gemini dijalankan terpisah sebagai bukti | Pengujian otomatis tidak boleh bergantung pada kuota layanan eksternal | NFR-04, 3 Tahap 6 | Tetap |
| 2026-12-13 | 2 | Uji nyata pertama gagal: HTTP 403 `PERMISSION_DENIED`, "Gemini API free tier is not available for this project" | Akun/project key pertama tidak memiliki akses free tier; bukan masalah model maupun kode | Tabel 4.16 | Selesai |
| 2026-12-13 | 2 | Penyelesaian 403: `GEMINI_API_KEY` diganti dengan key dari project yang aktif; model, parameter, dan kode tidak diubah | Model dan konfigurasi harus sama dengan Tabel 4.16, sehingga substitusi model tidak dilakukan | Tabel 4.16 | Tetap |
| 2026-12-13 | 2 | Uji nyata 3 kelas TDEE (low 1717,01 / mid 2442,46 / high 3971,00 kkal) berhasil HTTP 200; seluruh `tkpi_food_id` dikenal, tanpa retry, dan semuanya tersimpan | Bukti keterhubungan dan format keluaran Prototipe 1 untuk Bab 5 | 3 Tahap 6 | Tetap |
| 2026-12-13 | 2 | Energi ketiga respons dihitung ulang dari `tkpi_foods` oleh skrip sekali pakai di `storage/app/private/bukti-prototipe-1/skrip-hitung-ulang-tkpi.php` (di luar `app/`, tidak masuk repository). Hasil: deviasi 0,00% pada 21 item; CCR TKPI 99,98 / 99,98 / 86,89 | Memverifikasi klaim model terhadap data resmi tanpa mengubah kode Prototipe 1 | 4.5.3, 3 Tahap 6 | Bahan Bab 5 |
| 2026-12-13 | 2 | Deviasi nol muncul karena daftar kandidat sudah memuat energi per 100 g dan gramasi yang dipilih model berupa angka bulat; ketidakpatuhan kelas high (CCR 86,89%) bukan akibat salah hitung, melainkan porsi yang terlalu besar | Menjaga interpretasi Bab 5: MAPE tidak otomatis membedakan kondisi percobaan saat konteks TKPI lengkap | 4.5.3 | Bahan Bab 5 |
| 2026-12-13 | 3 | `MenuValidationService` diisi penuh: (1) kelengkapan struktur + keabsahan ID, (2) hitung ulang energi `(port/100) x energy_kcal`, (3) CCR dan selisih, (4) umpan balik korektif untuk retry | Empat tahap validasi Tabel 4.20 harus deterministik dan tidak bergantung pada model | 4.5.3, Tabel 4.20 | Selesai |
| 2026-12-13 | 3 | `estimated_energy_kcal` dari model tidak lagi dipakai sebagai angka tampilan; hanya disalin ke `llm_claimed_energy_kcal` untuk audit deviasi | Angka yang disimpan dan ditampilkan harus berasal dari TKPI | 4.5.3 | Selesai |
| 2026-12-13 | 3 | ID dianggap sah bila ada di `tkpi_foods` **dan** termasuk kandidat sesi berjalan; dua kegagalan itu dipisah pada umpan balik | ID yang ada di TKPI tetapi tidak ditawarkan tetap melanggar basis data terbatas (SQL RAG) | 4.4, 4.5.3 | Tetap |
| 2026-12-13 | 3 | Batas keras 4 panggilan Gemini per permintaan: 1 awal + 2 retry ID + 1 retry CCR | Bab 4 menyebut batas retry per jenis kegagalan, bukan batas total; tanpa batas total dua jenis retry dapat menumpuk | 4.5.3 | Tetap |
| 2026-12-13 | 3 | `retry_count` menyimpan jumlah percobaan ulang yang benar-benar terjadi pada respons yang akhirnya disimpan (retry ID + retry CCR) | Kolom Tabel 4.13 harus mencerminkan biaya nyata satu rekomendasi | Tabel 4.13 | Tetap |
| 2026-12-13 | 3 | Total energi = jumlah energi per butir yang masing-masing dibulatkan 2 desimal; CCR dan selisih memakai total itu | Konsisten dengan nilai per butir yang disimpan di `calculated_energy_kcal` | 4.5.3 | Tetap |
| 2026-12-13 | 3 | CCR tetap di bawah 90% setelah satu retry: menu tetap disimpan dan ditampilkan dengan penanda di luar toleransi (SR-09), bukan dibuang | Pengguna tetap memperoleh menu, sistem tetap menandai ketidakpatuhan secara jujur | SR-09, 4.5.3 | Tetap |
| 2026-12-13 | 3 | Pengujian validasi mengunci kandidat RAG lewat helper `fakeCandidates()` di `tests/TestCase.php`, bukan memakai `ORDER BY RAND()` asli | Hasil acak membuat pembedaan "ID sah" dan "ID di luar kandidat" tidak dapat diuji | 4.4 | Tetap |
| 2026-12-13 | 3 | Baseline Prototipe 1 dipertahankan sebagai pembanding: CCR 99,98 / 99,98 / 86,89 (klaim LLM, sebelum hitung ulang) dengan deviasi 0,00% setelah hitung ulang TKPI | Angka ini menjadi titik awal Bab 5 sebelum validasi diuji ulang pada Prototipe 2 | 4.5.3, Bab 5 | Bahan Bab 5 |
| 2026-12-13 | 3 | Riwayat sesi (UC-04) memakai rute `GET /chat/sesi/{chatSession}` untuk membuka sesi dan `GET /chat?baru=1` untuk percakapan baru; sesi aktif disimpan di Laravel session, bukan di URL | Warna wireframe Tabel 4.36 menampilkan panel riwayat dengan satu sesi terpilih; ID sesi tidak perlu dibawa-bawa di setiap formulir | 4.6.3 (UC-04), Tabel 4.36 | Selesai |
| 2026-12-13 | 3 | Baris `chat_sessions` baru dibuat saat pesan pertama dikirim, bukan saat tombol "Percakapan Baru" ditekan; penanda `0` di Laravel session berarti "percakapan baru yang masih kosong" | Menghindari sesi kosong tanpa judul yang menumpuk di riwayat | Tabel 4.11 | Tetap |
| 2026-12-13 | 3 | Kepemilikan sesi diverifikasi ganda: `user_profile_id` milik profil aktif dan `session_token` pada baris sesi sama dengan token aktif; ketidakcocokan dibalas 403, sesi yang tidak ada dibalas 404 | NFR keamanan: riwayat tidak boleh terbaca lintas pengunjung | 4.6.3, NFR-04 | Selesai |
| 2026-12-13 | 3 | Daftar sesi diurutkan `updated_at` terbaru dan `updated_at` diperbarui setiap ada pesan baru; pesan dimuat dengan eager loading `mealRecommendation.items.tkpiFood` | Menghindari kueri per pesan (N+1) saat riwayat panjang dibuka | 4.6.3 | Tetap |
| 2026-12-13 | 3 | Sesi yang hanya berisi teks (mis. penolakan topik) dirender tanpa kartu menu karena `recommendation` bernilai null | Menjaga riwayat campuran tetap aman ditampilkan | Tabel 4.36 | Tetap |
| 2026-12-13 | 3 | `INERTIA_SSR_ENABLED=false` pada `.env`, `.env.example`, dan `phpunit.xml` | Proyek tidak memiliki bundel SSR; Inertia v3 tetap mencoba menghubungi server render dan permintaan itu ikut terekam `Http::fake` sehingga mengacaukan pengujian | tidak dirinci | Tetap |
| 2026-12-13 | 3 | Sidebar riwayat memakai warna netral (tombol gelap) mengikuti wireframe; emerald hanya untuk status patuh | Keputusan UI: penyelarasan penuh dikerjakan setelah backend beku | Tabel 4.36 | Dilanjutkan di Fase 3 UI |

| 2026-12-13 | 3 | Pencocokan nama pangan (Kondisi 1 dan 2) memakai **cakupan token**: jumlah token kueri yang muncul pada nama kandidat dibagi jumlah token kueri. Bukan rasio LCS karakter | Uji pada 58 butir Tabel B-2 menunjukkan LCS karakter hanya menghasilkan 67,24% cocok dan salah entri (mis. `Telur ayam rebus` cocok ke `Telur ayam, dadar, masakan`, 251 kkal, bukan `Telur ayam ras, rebus`, 138 kkal) | 3.2.3, Persamaan 2.5 | Tetap |
| 2026-12-13 | 3 | Pemetaan ambang 0,92 dan 0,75 ke cakupan token: 0,92 berarti **semua** token kueri ada di nama kandidat (skor 1,0); 0,75 berarti minimal 3/4 atau 4/5 token kueri ada; di bawah 0,75 tidak ditemukan | Cakupan token bernilai diskret, sehingga ambang desimal tidak dapat dipakai apa adanya. Konsekuensi: untuk kueri 1â€“3 token, status "kemungkinan cocok" tidak pernah muncul | 3.2.3 | Tetap |
| 2026-12-13 | 3 | Kata olahan (`rebus`, `kukus`, `goreng`, `bakar`, `panggang`, `segar`, `mentah`, `suwir`, `fillet`, `tanpa`, `kulit`) **dipertahankan** saat penyeragaman; hanya kata penghubung (`dan`, `dengan`, `serta`, `atau`, `untuk`, `buah`) yang dibuang | Kata olahan membedakan entri TKPI. Varian yang membuangnya menghasilkan 75,86% cocok tetapi salah entri pada telur, sehingga deviasi energi Kondisi 1/2 menjadi bias | 3.2.3 | Tetap |
| 2026-12-13 | 3 | Sinonim hanya diterapkan pada nama keluaran model, tidak pada nama TKPI, dan penerapannya per token | Penerapan dua arah membuat `Pisang ambon, segar` menjadi `pisang ambon ambon`; penggantian berbasis regex juga menempel dua kali | 3.2.3 | Tetap |
| 2026-12-13 | 3 | Bila beberapa kandidat berskor sama: bentuk `segar`/`mentah` dipilih hanya ketika skor tertinggi penuh dan kandidatnya tunggal; selain itu status **verifikasi manual** dan kandidatnya dicatat di `docs/verifikasi-manual-kandidat.md` | Pemilihan otomatis pada skor seri akan mengarang keputusan yang tidak diatur skripsi | 3.2.3 | Tetap |
| 2026-12-13 | 3 | Hasil matcher pada 58 butir Tabel B-2: **43 cocok (74,14%)**, 0 kemungkinan, 12 tidak ditemukan, 3 verifikasi manual; skripsi 47 cocok (81,03%), 3, 5, 3. Selisih tidak disetel | Tiga pasangan butir membuktikan status Bab 3 bergantung penilaian manual: `Dada ayam` verifikasi vs `Dada ayam bakar/fillet/panggang/suwir/tanpa kulit` cocok; `Kentang` cocok vs `Kentang rebus` verifikasi; `Brokoli dan wortel` cocok vs `Selada dan tomat` tidak ditemukan. String identik setelah normalisasi tidak dapat menghasilkan dua status | 3.2.3, Tabel 3.4, Tabel 3.5 | Tetap |
| 2026-12-13 | 3 | Rincian empat varian (Aâ€“D), daftar 12 butir tidak ditemukan, dan 11 perbedaan status disimpan di `docs/uji-matcher-bab3.md` | Diperlukan untuk menjelaskan metode pencocokan di Bab 3/4 dan selisih angka pada Bab 5 | 3.2.3 | Tetap |
| 2026-12-13 | 3 | `config/pencocokan.php`, `app/Services/FoodNameMatcher.php`, dan `database/data/uji-pendahuluan-bab3.php` dibekukan bersama tag `freeze-uji-p2`; daftar kata, sinonim, dan ambang tidak boleh diubah setelah hasil P01â€“P20 dilihat | Menjaga agar angka Kondisi 1 dan 2 dapat dipertanggungjawabkan dan tidak disetel setelah melihat hasil | tidak dirinci | Tetap |

| 2026-12-13 | 3 | **Perubahan skema:** `meal_recommendations` mendapat kolom `initial_ccr_percent` DECIMAL(5,2) NULL setelah `ccr_percent` (migration `2026_12_13_000001`) | Bab 5 butuh `ccr_awal`, yaitu CCR percobaan pertama sebelum retry gramasi. Kolom ini tidak ada pada Tabel 4.13 sehingga Bab 4 perlu direvisi | Tabel 4.13, Tabel 4.20 | Tetap |
| 2026-12-13 | 3 | `MenuValidationService` menyimpan penghitung `idRetryCount`, `ccrRetryCount`, dan `initialCcrPercent` per eksekusi; `resetRun()` membersihkannya di awal setiap permintaan | `retry_count` di Tabel 4.13 hanya menyimpan total, sedangkan ekspor Bab 5 butuh `retry_id` dan `retry_ccr` terpisah. Penghitung di layanan dipakai agar tidak menambah kolom basis data | Tabel 4.13, Tabel 4.20 | Tetap |
| 2026-12-13 | 3 | Keputusan manual butir seri disimpan di `database/data/verifikasi-manual.php` (sebelum freeze hanya 3 kasus Tabel B-2 plus satu kalimat aturan); butir seri baru ditulis command ke CSV verifikasi dengan kolom keputusan kosong | Command tidak boleh menebak keputusan. Aturan: butir tanpa keputusan dianggap `tidak ditemukan` sehingga tidak masuk MAPE utama maupun sensitivitas | 3.2.3, Persamaan 2.5 | Tetap |
| 2026-12-13 | 3 | Dataset 20 profil dibaca dari `database/data/profil-uji-p01-p20.csv` dengan header `profil,jenis_kelamin,usia,berat_kg,tinggi_cm,aktivitas,bmr_kcal,tdee_kcal`; nilainya dari Lampiran B Tabel B-1 | Memisahkan data uji dari kode. Tes menghitung ulang BMR/TDEE dan melaporkan seluruh selisih, bukan hanya yang pertama gagal | Lampiran B | Tetap |

