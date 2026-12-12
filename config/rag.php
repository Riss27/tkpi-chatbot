<?php

/**
 * Parameter implementasi SQL-Based RAG.
 *
 * Bab 4.4.1 hanya memberi arah penyaringan (pangan berdensitas rendah untuk
 * TDEE rendah, padat energi untuk TDEE tinggi) tanpa angka batas. Nilai di
 * bawah ini adalah keputusan pembangunan dan wajib dicatat pada
 * docs/catatan-implementasi.md bila diubah.
 */
return [

    // Kuota kandidat per komponen menu: titik tengah rentang Tabel 4.15.
    // Total = 65, berada di dalam batas 50-80 kandidat (SR-07).
    'quotas' => [
        'carb' => 14,
        'animal_protein' => 18,
        'plant_protein' => 8,
        'vegetable' => 11,
        'fruit' => 8,
        'complement' => 6,
    ],

    // Pemetaan 12 kelompok pangan TKPI ke 6 komponen menu (Tabel 4.15).
    'groups' => [
        'carb' => ['Serealia', 'Umbi'],
        'animal_protein' => ['Daging dan Unggas', 'Ikan, Kerang dan Udang', 'Telur', 'Susu'],
        'plant_protein' => ['Kacang, Biji dan Bean'],
        'vegetable' => ['Sayur'],
        'fruit' => ['Buah'],
        'complement' => ['Lemak dan Minyak', 'Gula, Sirup dan Konfeksi', 'Minuman'],
    ],

    // Batas energi per 100 gram berdasarkan kelas TDEE.
    // Bab 4.4.1 tidak menentukan batas inklusif/eksklusif, sehingga dipakai:
    // low: TDEE < 2000, mid: 2000 <= TDEE <= 3000, high: TDEE > 3000.
    // Hanya diterapkan pada komponen karbohidrat (Serealia + Umbi) agar
    // minyak, daging olahan, dan kelompok lain tidak tersaring habis.
    'energy_cap' => [
        'low' => 200,
        'mid' => 350,
        'high' => null,
    ],

    // Jumlah pesan riwayat yang dikirim ke Gemini (SR-10: 6-10 pesan).
    'chat_history_limit' => 8,
];
