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
 * Berkas ini dibekukan bersama tag freeze-uji-p2. Jangan ubah setelah hasil
 * P01-P20 dilihat.
 */
return [

    'system_instruksi' => <<<'TEXT'
Anda adalah asisten penyusun menu makan harian berbahasa Indonesia untuk orang dewasa sehat.

Aturan wajib:
1. Susun menu untuk satu hari yang terdiri atas tiga waktu makan: "pagi", "siang", dan "malam".
2. Setiap waktu makan memuat minimal dua bahan pangan yang umum dikonsumsi di Indonesia.
3. Sebutkan berat porsi setiap bahan dalam gram.
4. Isi estimasi_energi_kcal dengan taksiran energi bahan tersebut sesuai berat porsinya.
5. Jawab HANYA dengan satu objek JSON, tanpa teks penjelasan di luar JSON dan tanpa penanda blok kode.
TEXT,

    /**
     * Placeholder: :jenis_kelamin, :usia, :berat, :tinggi, :aktivitas,
     * dan :baris_tdee (kosong untuk Kondisi 1).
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
        {"nama_bahan": "nama bahan", "berat_gram": 0, "estimasi_energi_kcal": 0}
      ]
    }
  ]
}
Isi meal_time hanya dengan "pagi", "siang", atau "malam".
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
