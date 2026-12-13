# Daftar Revisi Naskah (Bab 3 dan Bab 4)

Sumber pembanding: naskah `bab 1 sampai bab 6.pdf` halaman PDF 31-68
(halaman cetak 4-1 sampai 4-37) untuk Bab 4, `Skripsi Faris terbaru.pdf`
halaman PDF 44-45 (halaman cetak 3-7 sampai 3-8) untuk Bab 3,
`docs/catatan-implementasi.md`, dan kode yang sudah ada pada repositori.

Nomor halaman memakai halaman cetak naskah, bukan halaman PDF. Setelah naskah
diedit, nomor halaman akan bergeser; gunakan kolom "Letak" sebagai acuan utama.

## Ringkasan

- 12 revisi wajib pada Bab 4: memperbaiki ketidaksesuaian naskah dengan kode
  atau dengan catatan implementasi.
- 4 revisi konsistensi pada Bab 4: salah nomor tabel, salah ketik, dan teks
  yang bertentangan dengan tabel lain di Bab 4 sendiri.
- 4 revisi Bab 3: menambahkan nama algoritma pencocokan nama, memetakan ambang
  0,92 dan 0,75 ke nilai yang mungkin, serta menjelaskan mengapa 81,03% tidak
  dapat direproduksi sepenuhnya secara otomatis.
- Seluruh 4 klaim naskah yang sempat tertunda pada Fase 3 kini telah terpenuhi
  (P-04 diselesaikan pada commit `0083b51`). Tiga klaim lain sudah didukung kode
  dan uji sejak commit `1b33d45`.

## Daftar revisi

| No | Hal. | Letak | Sebelum | Sesudah | Dasar |
|---|---|---|---|---|---|
| R-01 | 4-14 | 4.5.1, kalimat sebelum Tabel 4.17 | "konfigurasi pemanggilan API ditetapkan pada Tabel 4.18" | "konfigurasi pemanggilan API ditetapkan pada Tabel 4.17" | Keterangan tabel tertulis Tabel 4.17; nomor 4.18 dipakai tabel skema JSON |
| R-02 | 4-15 | 4.5.1 butir 2 dan 3 | "(intent = \"recommendation\")" dan "(intent = \"explanation\")" | "(response_type = \"recommendation\")" dan "(response_type = \"explanation\")" | Field JSON yang benar adalah `response_type`; `intent` tidak ada pada skema Tabel 4.18 |
| R-03 | 4-15 | 4.5.1, daftar empat blok payload, butir 1 | "panduan pembagian porsi tiga waktu makan" | "kewajiban menyusun tiga waktu makan dan menyesuaikan total energi dalam toleransi ±10%" | `system_instruction` pada `GeminiService` tidak memuat persentase alokasi porsi |
| R-04 | 4-15 | 4.5.1, daftar empat blok payload, butir 2 | "hanya menyertakan 6 hingga 10 pesan terakhir" | "hanya menyertakan 6 hingga 10 pesan terakhir, dan pada implementasi ditetapkan 8 pesan terakhir" | `config/rag.php` menetapkan `chat_history_limit = 8` |
| R-05 | 4-12 | 4.4.1 butir 2 | "Target TDEE pengguna dipetakan ke dalam alokasi proporsi energi tiga waktu makan harian ... Pada pengguna dengan target TDEE tinggi ... kueri SQL memprioritaskan variasi bahan pangan padat energi" | Alokasi 25-30% pagi, 35-40% siang, dan 30-35% malam dinyatakan sebagai acuan perancangan porsi yang wajar. Kueri SQL sendiri menyaring kandidat dengan kuota tetap per komponen dan batas densitas energi per kelas TDEE, bukan dengan membagi rentang energi per waktu makan. Kepatuhan total energi ditegakkan pada tahap validasi melalui CCR | `RagService` tidak memakai alokasi energi waktu makan; kueri hanya memakai kelompok, kuota, dan batas energi |
| R-06 | 4-12 | 4.4.1 butir 2, setelah kalimat densitas energi | Belum ada angka batas | "Batas energi per 100 g yang diterapkan: TDEE < 2.000 kkal → maksimal 200 kkal/100 g; 2.000 ≤ TDEE ≤ 3.000 kkal → maksimal 350 kkal/100 g; TDEE > 3.000 kkal → tanpa batas. Batas ini hanya dikenakan pada komponen karbohidrat (Serealia dan Umbi), dan entri 0 kkal tidak diikutkan." | `config/rag.php` dan `RagService::energyCap()`; catatan implementasi 2026-12-13 |
| R-07 | 4-12 | Judul Tabel 4.15 | "Alokasi Target Energi dan Stratifikasi Kelompok Kandidat Pangan" | "Stratifikasi Kuota Kandidat Pangan per Komponen Menu" | Isi tabel hanya kuota kandidat; tidak ada kolom alokasi energi |
| R-08 | 4-12 sampai 4-13 | Tabel 4.15, kolom Alokasi Kuota Kandidat | 12-16, 14-22, 6-10, 8-14, 6-10, 4-8 (total 50-80) | Pertahankan rentang sebagai amplop rancangan, lalu tambahkan satu kalimat di bawah tabel: "Nilai yang diterapkan pada implementasi adalah 14, 18, 8, 11, 8, dan 6 butir, sehingga total kandidat 65 butir." | Catatan implementasi 2026-12-13; total 65 berada dalam 50-80 |
| R-09 | 4-13 | Tabel 4.16 Kueri SQL | `SELECT id, tkpi_code, food_name, food_group, energy_kcal ... AND energy_kcal BETWEEN :min_energy AND :max_energy` | `SELECT id, food_name, food_group, energy_kcal FROM tkpi_foods WHERE food_group IN ('Serealia', 'Umbi') AND energy_kcal > 0 AND energy_kcal <= :max_energy ORDER BY RAND() LIMIT 14;` | `RagService::query()` tidak memakai batas bawah, membuang energi 0 kkal, dan `tkpi_code` tidak pernah dikirim ke prompt |
| R-10 | 4-13 | 4.4.2, setelah paragraf format grounding | Belum disebut | Tambahkan: "Entri dengan energi 0 kkal (air) tidak diikutkan sebagai kandidat, dan urutan kandidat diacak sebelum dikirim agar model tidak bias memilih butir di awal daftar." | `RagService::retrieve()` memakai `energy_kcal > 0` dan `shuffle()`; dua keputusan ini belum tercatat di catatan implementasi |
| R-11 | 4-16 | Tabel 4.19 Contoh Struktur JSON | `"meal_time": "siang", "items": []` dan `"meal_time": "malam", "items": []` | Isi setiap waktu makan dengan minimal dua item, atau beri keterangan "contoh dipotong untuk menghemat ruang" | Bertentangan dengan aturan Tabel 4.18: minimal 2 bahan per waktu makan saat `recommendation` |
| R-12 | 4-17 | 4.5.3 langkah 1 | "memeriksa apakah array `meals` mencakup ketiga waktu makan (pagi, siang, malam), memastikan setiap `portion_gram` > 0" | "memeriksa apakah `meals` memuat tepat tiga nilai `meal_time` unik (pagi, siang, malam), memastikan setiap waktu makan berisi minimal dua item, dan memastikan setiap `portion_gram` > 0" | Aturan minimal dua item ada di Tabel 4.18 tetapi tidak masuk kriteria validasi struktural |
| R-13 | 4-18 | Tabel 4.20 baris "Keberadaan `tkpi_food_id` di MySQL" | Kriteria: "100% ID ditemukan pada `tkpi_foods` & daftar kandidat" | Kriteria: "Struktur lengkap (3 waktu makan, minimal 2 item per waktu makan, porsi > 0) dan 100% ID ditemukan pada `tkpi_foods` serta daftar kandidat" | Menyatukan pemeriksaan struktur dan ID pada satu tahap, sesuai 4.5.3 |
| R-14 | 4-7 | 4.3.1 paragraf token sesi | "melalui Laravel Session dan Cookie yang disimpan sebagai kolom `session_token`" | "melalui Laravel Session dan cookie `tkpi_session` (UUID, httpOnly, sameSite lax, berlaku satu tahun) yang disimpan sebagai kolom `session_token`" | `EnsureSessionToken`; catatan implementasi 2026-12-13 |
| R-15 | 4-11 | Judul butir 6 sebelum Tabel 4.14 | "Tabel `meal_recommedation_items`" | "Tabel `meal_recommendation_items`" | Salah ketik; nama resmi sesuai Tabel 4.14 |
| R-16 | 4-11 | Keterangan kolom `title` pada Tabel 4.11 | "diambil dari potongan pesan pertama pengguna" | "diambil dari potongan pesan pertama pengguna, dipotong maksimal 60 karakter pada implementasi" | `ChatController::currentSession()` memakai `Str::limit(..., 60)`; kolom basis data tetap 120 |

## Klaim yang belum terpenuhi sampai Fase 3 selesai

Bagian ini memisahkan klaim naskah yang sudah didukung kode dari klaim yang
belum. Status diperiksa pada commit `1b33d45`, 13 Desember 2026.

| No | Hal. | Letak | Klaim | Status per 2026-12-13 | Bukti |
|---|---|---|---|---|---|
| P-01 | 4-19 | Tabel 4.21 COMP-01 | `ChatPage` menyajikan daftar sesi riwayat | Terpenuhi | `ChatController::index` dan `tests/Feature/ChatSessionTest.php` (9 uji lulus) |
| P-02 | 4-19 | Tabel 4.21 COMP-07 | `MenuValidationService` memvalidasi ID, menjalankan auto-retry, menghitung ulang energi | Terpenuhi | `app/Services/MenuValidationService.php`, `tests/Feature/MenuValidationServiceTest.php` (11 uji lulus) |
| P-03 | 4-17 sampai 4-18 | 4.5.3 dan Tabel 4.20 | Auto-retry 2 kali untuk ID tidak valid dan 1 kali untuk CCR < 90% | Terpenuhi | `ChatController::store` dengan `MAX_ATTEMPTS = 4`; uji BB2-06 dan BB2-07 |
| P-04 | 4-19 | Tabel 4.21 COMP-08 | Lencana kepatuhan dan selisih energi tampil di kartu menu | Terpenuhi (commit `0083b51`) | `MenuCard.jsx` dan `ComplianceBadge.jsx` menampilkan lencana `Sesuai target` / `Di luar toleransi ±10%` berdasarkan `is_compliant` serta catatan hitung ulang TKPI |

## Keputusan metodologis

| Kode | Pertanyaan | Keputusan | Status |
|---|---|---|---|
| K-01 | Algoritma skor kemiripan nama untuk Kondisi 1 dan 2 | **Varian D**: cakupan token dengan kata olahan dipertahankan. Skor = jumlah token unik nama model yang muncul pada nama kandidat dibagi jumlah token unik nama model. Kata penghubung yang dibuang hanya `dan`, `dengan`, `serta`, `atau`, `untuk`, dan `buah`; kata olahan seperti `rebus`, `kukus`, `goreng`, `segar`, dan `mentah` tetap dipakai. Sinonim diterapkan hanya pada nama keluaran model | Selesai. Hash per komponen: `config/pencocokan.php` `74d114f`, `FoodNameMatcher` `a67caaf`, data 58 butir `7bc3ac9`, tes dan docs `1b33d45`. Tag pembekuan: `freeze-uji-p2` (`f9d22a3`) |
| K-02 | Perlakuan kegagalan struktur (waktu makan kurang, item kurang dari dua) | Perlakukan seperti ID tidak valid: retry maksimal dua kali, lalu tolak | Selesai, sesuai `MenuValidationService` |
| K-03 | Klaim alokasi energi waktu makan pada 4.4.1 | Ubah naskah seperti R-05; `system_instruction` tidak diubah | Selesai |
| K-04 | Butir berstatus verifikasi manual pada MAPE | MAPE utama hanya memakai butir yang cocok otomatis. Cakupan pelaporan dipisah pada Tabel 5.9. MAPE sensitivitas dihitung terpisah dengan butir verifikasi manual yang sudah diputuskan per butir | Diputuskan 2026-12-13, sebelum hasil 60 eksekusi dilihat |

Dasar K-04 adalah Bab 3 sendiri. Naskah 3.2.3 menyatakan deviasi 15,61%
"dihitung dari 47 butir", yaitu jumlah butir berstatus cocok, bukan 58 butir.
Keputusan ini mempertahankan definisi itu agar Tabel 5.10 sebanding dengan
Tabel 3.4, lalu menambahkan satu angka sensitivitas agar pengaruh keputusan
manual dapat dilihat.

Konsekuensi yang harus dijaga:

1. `n` pada MAPE utama adalah jumlah butir cocok otomatis, bukan seluruh butir.
2. Butir kemungkinan cocok dan tidak ditemukan tidak masuk MAPE, tetapi
   jumlahnya tetap dilaporkan pada Tabel 5.9.
3. Butir verifikasi manual diputuskan satu per satu memakai nama dan kelompok
   pangan, dicatat pada lampiran, lalu dimasukkan hanya ke MAPE sensitivitas.
4. Kedua angka dilaporkan. MAPE utama dipakai untuk membandingkan kondisi;
   MAPE sensitivitas dipakai sebagai uji ketahanan kesimpulan.

## Revisi Bab 3

Revisi ini diperlukan karena Bab 3 menjelaskan tahapan pencocokan nama tanpa
menyebut algoritmanya, sedangkan Bab 5 harus memakai algoritma yang sama agar
angka Tabel 5.9 dan 5.10 sebanding. Semua revisi berada pada Subbab 3.2.3,
halaman cetak 3-7 sampai 3-8.

| No | Hal. | Letak | Sebelum | Sesudah | Dasar |
|---|---|---|---|---|---|
| B3-01 | 3-7 | 3.2.3, paragraf metode pencocokan | "pencocokan persis, penyeragaman nama, dan kemiripan nama dengan ambang 0,92 untuk status cocok dan 0,75 untuk kemungkinan cocok" tanpa menyebut algoritma | Tambahkan setelah kalimat itu: "Kemiripan nama dihitung dengan cakupan token (token coverage), yaitu proporsi token nama keluaran model yang muncul pada nama kandidat TKPI." | Bab 3 tidak menamai algoritma; implementasi memakai `FoodNameMatcher` dengan cakupan token (varian D) |
| B3-02 | 3-7 sampai 3-8 | 3.2.3, pemetaan ambang | Ambang 0,92 dan 0,75 disebut sebagai ambang kemiripan tanpa penjelasan nilai yang mungkin | Tambahkan: "Karena cakupan token bernilai diskret, ambang 0,92 hanya terpenuhi bila seluruh token kueri muncul pada nama kandidat (skor 1,0) untuk kueri sampai 12 token; 11 dari 12 token hanya bernilai 0,9167. Ambang 0,75 terpenuhi bila sedikitnya tiga dari empat token (0,750) atau empat dari lima token (0,800) muncul. Kueri satu sampai tiga token karena itu tidak pernah menghasilkan status kemungkinan cocok. Dua kandidat dengan selisih skor maksimal 0,02 dianggap sama kuat dan diberi status verifikasi manual." | `config/pencocokan.php`, `FoodNameMatcher::coverage()` dan `match()` |
| B3-03 | 3-8 | 3.2.3, kalimat "Dari 58 butir menu, 47 butir (81,03%) berhasil dicocokkan" | Angka 81,03% dilaporkan tanpa catatan reproduksibilitas | Tambahkan setelah kalimat itu: "Angka tersebut dihasilkan oleh prosedur pada Subbab 3.2.3 dengan cakupan token. Sebagian status pada Tabel 3.4 ditetapkan melalui penilaian manual atas butir yang skornya berdekatan, sehingga angka itu tidak dapat direproduksi sepenuhnya oleh skrip otomatis. Perbandingan hasil tiap varian algoritma disajikan pada Tabel 3.6." | Tiga butir berstatus verifikasi manual; hasil reproduksi berbeda pada beberapa butir |
| B3-04 | 3-7 | 3.2.3, setelah daftar tahapan pencocokan | Belum ada rujukan aturan operasional | Tambahkan: "Daftar kata penghubung, daftar sinonim, ambang status, toleransi skor seri, dan preferensi bentuk segar dibekukan pada `config/pencocokan.php` dan disalin pada Lampiran C agar prosedur dapat diperiksa ulang." | Aturan harus tetap sama antara Bab 3 dan Bab 5; berkas tidak boleh diubah setelah hasil P01-P20 dilihat |

**Tabel 3.6 Perbandingan Varian Algoritma Pencocokan Nama**

Tabel ini belum diberi nomor final; sesuaikan dengan penomoran Bab 3 saat
naskah diedit. Angka diambil dari `docs/uji-matcher-bab3.md` (commit `1b33d45`),
hasil pengujian `FoodNameMatcher` terhadap 58 butir Tabel B-2.

| Varian | Dasar skor | Kata olahan | Cocok n (%) | Kemungkinan cocok n (%) | Tidak ditemukan n (%) | Verifikasi manual n (%) | Selisih cocok vs Tabel 3.4 | Catatan |
|---|---|---|---|---|---|---|---|---|
| A | Rasio longest common subsequence karakter | Dibuang | 39 (67,24) | 1 (1,72) | 18 (31,03) | 0 (0,00) | 8 butir lebih sedikit | `Telur ayam rebus` salah cocok ke `Telur ayam, dadar, masakan` (251 kkal) |
| B | Nilai tertinggi antara rasio LCS dan cakupan token | Dibuang | 44 (75,86) | 0 (0,00) | 7 (12,07) | 7 (12,07) | 3 butir lebih sedikit | Sama dengan C pada data ini; tetap salah entri pada telur |
| C | Cakupan token | Dibuang | 44 (75,86) | 0 (0,00) | 7 (12,07) | 7 (12,07) | 3 butir lebih sedikit | Kata olahan yang dibuang membuat entri olahan bertabrakan |
| D | Cakupan token | Dipertahankan | 43 (74,14) | 0 (0,00) | 12 (20,69) | 3 (5,17) | 4 butir lebih sedikit | Dipakai pada Bab 5; 11 butir berbeda status, rincian pada `docs/uji-matcher-bab3.md` |
| Acuan Tabel 3.4 | Penilaian naskah | Tidak diketahui | 47 (81,03) | 3 (5,17) | 5 (8,62) | 3 (5,17) | 0 | Angka yang harus dijelaskan |

Keterangan pengisian:

1. Varian D adalah yang dipakai pada Bab 5. Baris A-C hanya pembanding untuk
   menjelaskan mengapa D dipilih.
2. Jumlah verifikasi manual varian D sama dengan Tabel 3.4, yaitu tiga butir.
   Perbedaan 11 butir berasal dari kata olahan dan bentuk potongan yang tidak
   dipakai pada nama TKPI (`tanpa kulit`, `panggang`, `suwir`, `rebus`,
   `fillet`), bukan dari daftar kata yang disetel.
3. Tiga pasangan butir membuktikan status Tabel 3.4 bergantung pada penilaian
   manual: `Dada ayam` (verifikasi manual) dibandingkan `Dada ayam fillet`
   (cocok); `Kentang` (cocok) dibandingkan `Kentang rebus` (verifikasi manual);
   `Brokoli dan wortel` (cocok) dibandingkan `Selada dan tomat` (tidak
   ditemukan). Setelah penyeragaman, pasangan itu menunjuk entri yang sama,
   sehingga fungsi string tidak dapat memberi dua status berbeda.
4. Jangan menyesuaikan daftar kata atau sinonim agar angka cocok dengan naskah.
   Hash per komponen: `config/pencocokan.php` `74d114f`, `FoodNameMatcher`
   `a67caaf`, data 58 butir `7bc3ac9`, tes dan docs `1b33d45`. Tag pembekuan
   dipasang pada Gate E sebagai `freeze-uji-p2` (`f9d22a3`).

## Catatan implementasi yang belum tercatat

Saat kode Fase 3 selesai, tambahkan baris berikut ke
`docs/catatan-implementasi.md` agar Bab 5 dapat menjelaskan asal keputusan:

1. Entri `energy_kcal = 0` (air) tidak diikutkan sebagai kandidat RAG.
2. Kandidat diacak sebelum dikirim untuk menghindari bias urutan.
3. Judul sesi dipotong 60 karakter.
4. Batas minimal dua item per waktu makan diperiksa di `MenuValidationService`.
5. Kebijakan retry untuk kegagalan struktur, sesuai keputusan K-02.
6. Aturan pencocokan nama pada `config/pencocokan.php` dibekukan sebelum 60
   eksekusi dijalankan dan tidak diubah setelah hasil dilihat.
7. Butir verifikasi manual diputuskan per butir dan dicatat pada lampiran,
   terpisah dari MAPE utama (keputusan K-04).

## Perubahan skema basis data

Satu-satunya perubahan skema dari naskah Bab 4 adalah penambahan kolom `initial_ccr_percent` pada tabel `meal_recommendations` (migration 2026_12_13_000001, commit 02f9233). Kolom ini menyimpan CCR percobaan pertama sebelum auto-retry; bila tidak ada retry, nilainya sama dengan `ccr_percent`. Tipe: DECIMAL(5,2) NULL, posisi setelah `ccr_percent`.

## Temuan konsistensi dokumen

Temuan ini bukan kesalahan kode. Catat di Bab 5 bila diperlukan.

| No | Temuan | Keterangan |
|---|---|---|
| T-01 | TDEE P02 pada Lampiran B tertulis 1.939,82; hasil `round(1.251,50 × 1,55, 2)` adalah 1.939,83 | Selisih 0,01; implementasi memakai rumus, bukan angka tabel |
| T-02 | TDEE P04 pada Lampiran B tertulis 2.361,52; hasil `round(1.276,50 × 1,85, 2)` adalah 2.361,53 | Selisih 0,01; belum tercatat pada daftar quirk dokumen |
| T-03 | Nomor Tabel 4.17 dan 4.18 tertukar pada rujukan teks 4.5.1 | Lihat R-01 |
| T-04 | Judul butir 6 pada 4.3.2 menulis `meal_recommedation_items` | Lihat R-15 |
| T-05 | Tabel 4.19 memuat `items` kosong pada siang dan malam | Lihat R-11 |
| T-06 | Judul Tabel 3.4 tertulis "Hasil Uji Pendahulian Gemini pada Lima Profil" | Salah ketik; seharusnya "Pendahuluan" |
| T-07 | Subbab 3.2.3 melaporkan 81,03% tanpa menyebut algoritma pencocokan | Lihat B3-01 sampai B3-03 |
| T-08 | TDEE P01 pada Lampiran B tertulis 2.491,62; hasil `round(1.607,50 × 1,55, 2)` adalah 2.491,63 | Selisih 0,01; dicatat pada `catatan-implementasi.md` dan Subbab 5.5.2 butir j |
