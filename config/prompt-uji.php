<?php

/**
 * Teks prompt Kondisi 1 dan Kondisi 2 pengujian Bab 5.
 *
 * Definisi kondisi mengikuti Bab 3 (halaman 3-7) dan Tabel 1.1:
 * - Kondisi 1 (Gemini biasa): hanya data biometrik dan tingkat aktivitas,
 *   tanpa target TDEE dan tanpa akses TKPI.
 * - Kondisi 2 (Gemini dengan target TDEE): data yang sama ditambah target
 *   TDEE yang sama dengan sistem usulan, tetap tanpa akses TKPI.
 *
 * Keduanya memakai instruksi yang sama dan hanya berbeda pada ada/tidaknya
 * target TDEE. JSON diminta melalui instruksi prompt tanpa `response_schema`.
 *
 * Catatan: prompt ini meminta field `nama_bahan` agar matcher atau parser
 * kemudian dapat mengekstrak nama pangan untuk validasi/komparasi.
 *
 * Berkas ini dibekukan bersama tag freeze-uji-p2. Jangan ubah setelah hasil
 * P01-P20 dilihat.
 */
return [

    'system_instruksi' => <<<'TEXT'
Anda adalah asisten penyusun menu makan harian berbahasa Indonesia untuk orang dewasa sehat.

Aturan wajib:
1. Susun menu untuk satu hari yang terdiri atas tiga waktu makan: "pagi", "siang", dan "malam".
2. Setiap waktu makan memuat minimal dua bahan pangan yang umum dikonsumsi di Indonesia.
3. Sebutkan nama setiap bahan pangan (field `nama_bahan`).
4. Sebutkan berat porsi setiap bahan dalam gram (field `berat_gram`).
5. Isi estimasi_energi_kcal dengan taksiran energi bahan tersebut sesuai porsi yang Anda tentukan.
6. Jawab HANYA dengan satu objek JSON, tanpa teks penjelasan di luar JSON dan tanpa penanda blok kode.
TEXT,

  /**
   * Placeholder: :jenis_kelamin, :usia, :berat, :tinggi, :aktivitas,
   * :baris_tdee (kosong untuk Kondisi 1).
   */
    'permintaan' => <<<'TEXT'
Data pengguna:
- Jenis kelamin: :jenis_kelamin
- Usia: :usia tahun
- Berat badan: :berat kg
- Tinggi badan: :tinggi cm
- Tingkat aktivitas: :aktivitas
:baris_tdee
Susun menu makan untuk satu hari sesuai data pengguna di atas.

Jawab dengan bentuk JSON berikut:
{
  "assistant_message": "ringkasan singkat menu",
  "total_energi_kcal": 0,
  "meals": [
    {
      "meal_time": "pagi",
      "items": [
        {"nama_bahan": "Nasi putih", "berat_gram": 150, "estimasi_energi_kcal": 270}
      ]
    }
  ]
}
Isi meal_time hanya dengan "pagi", "siang", atau "malam".
Setiap item wajib memiliki field `nama_bahan`, `berat_gram`, dan `estimasi_energi_kcal`.
TEXT,

    /** Baris tambahan untuk Kondisi 2. Placeholder: :tdee. */
    'baris_tdee' => '- Target energi harian (TDEE): :tdee kkal',

    /** Label aktivitas yang dikirim ke model. */
    'label_aktivitas' => [
        'light' => 'ringan',
        'moderate' => 'sedang',
        'heavy' => 'berat',
    ],

    'label_jenis_kelamin' => [
        'male' => 'laki-laki',
        'female' => 'perempuan',
    ],

];
