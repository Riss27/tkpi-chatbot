<?php

/**
 * Aturan pencocokan nama pangan (Subbab 3.2.3).
 *
 * Berkas ini adalah SATU-SATUNYA tempat daftar kata dan sinonim pencocokan
 * berada. Isinya dibekukan bersama tag git freeze-uji-p2 dan tidak boleh
 * diubah setelah hasil P01-P20 dilihat.
 *
 * Tahapan pencocokan (lihat App\Services\FoodNameMatcher):
 *   1. pencocokan persis (nama sama setelah normalisasi)
 *   2. penyeragaman nama (kata penghubung dibuang, sinonim diterapkan)
 *   3. kemiripan nama dengan CAKUPAN TOKEN: bagian token kueri yang muncul
 *      pada nama kandidat. Ambang 0,92 dan 0,75 dipetakan ke cakupan token
 *      pada kunci 'ambang' di bawah.
 *   4. status "verifikasi manual" bila beberapa kandidat berskor sama
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Kata penghubung yang dibuang
    |--------------------------------------------------------------------------
    |
    | Hanya kata penghubung. Kata olahan (rebus, kukus, goreng, segar, mentah,
    | bakar, panggang, suwir, dan sejenisnya) SENGAJA DIPERTAHANKAN karena
    | membedakan entri TKPI: "Telur ayam ras, rebus" (138 kkal) berbeda dari
    | "Telur ayam, dadar, masakan" (251 kkal). Membuang kata olahan membuat
    | butir "Telur ayam rebus" salah cocok ke entri dadar.
    |
    */
    'kata_penghubung' => [
        'dan', 'dengan', 'serta', 'atau', 'untuk', 'buah',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sinonim dan penyeragaman frasa
    |--------------------------------------------------------------------------
    |
    | Memetakan kosakata keluaran model ke kosakata TKPI. Kunci dan nilai
    | sudah dinormalisasi (huruf kecil, tanpa tanda baca). Frasa terpanjang
    | dicocokkan lebih dulu. Sinonim hanya diterapkan pada nama keluaran model,
    | tidak pada nama TKPI.
    |
    */
    'sinonim' => [
        'oatmeal' => 'sereal',
        'oat' => 'sereal',
        'havermout' => 'sereal',
        'nasi merah' => 'nasi beras merah',
        'tahu putih' => 'tahu',
        'susu rendah lemak' => 'susu skim',
        'susu sapi low fat' => 'susu skim',
        'susu low fat' => 'susu skim',
        'pisang' => 'pisang ambon',
        'daging ayam' => 'ayam',
        'ayam fillet' => 'ayam',
        'kacang kedelai' => 'kedelai',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ambang status (Subbab 3.2.3) dan pemetaannya ke cakupan token
    |--------------------------------------------------------------------------
    |
    | Cakupan token = jumlah token kueri yang muncul pada nama kandidat dibagi
    | jumlah token kueri. Nilainya diskret: 1 token -> 0 atau 1; 2 token ->
    | 0, 0,5, atau 1; 3 token -> 0, 0,3333, 0,6667, atau 1.
    |
    | Pemetaan ambang:
    |   cocok (0,92)       -> semua token kueri ada di nama kandidat (1,0)
    |   kemungkinan (0,75) -> minimal 3/4 atau 4/5 token kueri ada
    |   di bawah 0,75      -> tidak ditemukan
    |
    | Konsekuensi yang harus dilaporkan: untuk kueri 1-3 token, status
    | "kemungkinan cocok" hanya muncul pada kueri 4 token ke atas (0,75).
    |
    */
    'ambang' => [
        'cocok' => 0.92,
        'kemungkinan' => 0.75,
    ],

    /*
    |--------------------------------------------------------------------------
    | Toleransi skor seri
    |--------------------------------------------------------------------------
    |
    | Dua kandidat dengan selisih skor <= nilai ini dianggap sama kuat dan
    | menghasilkan status "verifikasi manual".
    |
    */
    'toleransi_seri' => 0.02,

    /*
    |--------------------------------------------------------------------------
    | Preferensi bentuk olahan saat beberapa nama identik setelah penyeragaman
    |--------------------------------------------------------------------------
    |
    | Contoh: "Wortel" identik dengan "Wortel, segar", "Wortel, rebus", dan
    | "Wortel, kukus". Bentuk segar/mentah dipilih lebih dulu karena mewakili
    | bahan apa adanya, bukan hasil masakan. Preferensi HANYA dipakai bila
    | skor tertinggi penuh (1,0) dan menghasilkan satu kandidat tunggal;
    | selain itu statusnya verifikasi manual.
    |
    */
    'preferensi_olahan' => ['segar', 'mentah'],

];
