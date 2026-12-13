# Definisi Kondisi 1, 2, dan 3 — Kutipan dari Bab 3

Berkas ini berisi kutipan harfiah tentang tiga kondisi pembanding yang
didefinisikan pada Bab 3. Sesi kode memakainya untuk menulis prompt Fase 4
tanpa menafsir ulang. Rujukan halaman memakai nomor cetak (PDF − 30).

## Kondisi 1: Gemini biasa

> "Gemini biasa (hanya menerima data biometrik dan tingkat aktivitas tanpa
> target TDEE)" — PDF 43 (cetak 3-7), Subbab 3.2.1, paragraf penutup Tabel 3.3.

> "Setiap profil menerima prompt yang sama berisi data biometrik dan tingkat
> aktivitas, tanpa target energi dan tanpa akses ke TKPI." — PDF 43
> (cetak 3-7), Subbab 3.2.3, paragraf pertama.

> "JSON diminta melalui instruksi prompt tanpa skema dari API." — PDF 43
> (cetak 3-7), Subbab 3.2.3, paragraf pertama.

## Kondisi 2: Gemini dengan target TDEE

> "Gemini dengan target TDEE (menerima data profil lengkap beserta nilai
> target TDEE yang sama dengan sistem usulan)" — PDF 43 (cetak 3-7),
> Subbab 3.2.1, paragraf penutup Tabel 3.3.

## Kondisi 3: Sistem usulan

> "Target TDEE dan daftar kandidat pangan tersebut disisipkan ke dalam
> prompt untuk dikirimkan ke Google Gemini API guna menyusun kombinasi menu
> satu hari (pagi, siang, dan malam) beserta penjelasannya dalam format
> JSON terstruktur (Structured Output)." — PDF 46 (cetak 3-10), Subbab 3.4,
> paragraf ketiga.

> "backend Laravel mengambil kandidat bahan pangan dari 200 pangan TKPI
> terkurasi pada basis data MySQL melalui kueri SQL
> (Retrieval-Augmented Generation/RAG sederhana)" — PDF 46 (cetak 3-10),
> Subbab 3.4, paragraf ketiga.

> "Menghitung target energi harian secara deterministik menggunakan
> persamaan Mifflin-St Jeor dan faktor Physical Activity Level (PAL), lalu
> menerapkan pendekatan Retrieval-Augmented Generation (RAG) sederhana
> melalui kueri SQL untuk mengambil kandidat pangan TKPI sesuai target
> energi sebagai konteks bagi Gemini" — PDF 42 (cetak 3-6), Tabel 3.3 baris
> Metode.

> "Menggunakan Google Gemini API dengan fitur keluaran JSON terstruktur
> (Structured Output) yang dibatasi pada ID pangan, berat porsi, dan waktu
> makan, kemudian memvalidasi setiap ID pangan terhadap basis data MySQL
> dan menghitung ulang nilai energinya secara deterministik sebelum
> ditampilkan" — PDF 42 (cetak 3-6), Tabel 3.3 baris Teknologi.

> "Sebelum hasil disajikan kepada pengguna, backend Laravel melakukan
> validasi otomatis terhadap setiap ID pangan keluaran Gemini untuk
> memastikan seluruh bahan benar-benar terdaftar di basis data MySQL,
> kemudian menghitung ulang nilai energi per bahan dan total energi harian
> berdasarkan data TKPI." — PDF 47 (cetak 3-11), Subbab 3.4, paragraf keempat.

## Perbandingan berdasarkan kutipan

| Aspek | Kondisi 1 | Kondisi 2 | Kondisi 3 |
|---|---|---|---|
| Data biometrik dan aktivitas dikirim | Ya | Ya | Ya |
| Nilai target TDEE dikirim | Tidak | Ya | Ya |
| Daftar kandidat TKPI dikirim | Tidak | Tidak | Ya |
| Format keluaran | JSON via instruksi prompt | JSON via instruksi prompt | JSON terstruktur (Structured Output) |
| Validasi ID dan hitung ulang server | Tidak | Tidak | Ya |
