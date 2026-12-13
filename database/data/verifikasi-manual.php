<?php

/**
 * Keputusan manual untuk butir yang berhenti pada status "verifikasi manual".
 *
 * Sebelum tag freeze-uji-p2 berkas ini hanya memuat tiga kasus seri dari data
 * pendahuluan Bab 3. Butir seri baru yang muncul pada 60 eksekusi P01-P20
 * TIDAK ditulis di sini; command pengujian menuliskannya ke CSV verifikasi
 * dengan kolom keputusan kosong. Command tidak boleh menebak keputusan.
 *
 * Dibekukan bersama tag freeze-uji-p2.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Aturan satu kalimat
    |--------------------------------------------------------------------------
    |
    | Butir yang belum punya keputusan manual tidak dihitung pada MAPE utama
    | maupun MAPE sensitivitas, sehingga angkanya tidak bias ke kandidat yang
    | belum diputuskan.
    |
    */
    'aturan' => 'Butir dengan lebih dari satu kandidat berskor sama dan belum punya keputusan manual diperlakukan sebagai tidak ditemukan, sehingga tidak masuk perhitungan MAPE.',

    /*
    |--------------------------------------------------------------------------
    | Tiga kasus seri data pendahuluan Bab 3
    |--------------------------------------------------------------------------
    */
    'kasus' => [
        [
            'profil' => 'P01',
            'nama' => 'Dada ayam fillet',
            'skor' => 1.0,
            'kandidat' => [
                'Ayam, daging, bagian dada, bakar',
                'Ayam, daging, bagian dada, goreng',
                'Ayam, daging, bagian dada, rebus',
            ],
            'alasan' => 'Nama TKPI tidak membedakan bentuk potongan fillet.',
            'keputusan' => 'diterima',
        ],
        [
            'profil' => 'P03',
            'nama' => 'Dada ayam',
            'skor' => 1.0,
            'kandidat' => [
                'Ayam, daging, bagian dada, bakar',
                'Ayam, daging, bagian dada, goreng',
                'Ayam, daging, bagian dada, rebus',
            ],
            'alasan' => 'Kueri tidak menyebut cara pengolahan.',
            'keputusan' => 'ditolak',
        ],
        [
            'profil' => 'P05',
            'nama' => 'Telur ayam rebus',
            'skor' => 1.0,
            'kandidat' => [
                'Telur ayam ras, rebus',
                'Telur ayam kampung, rebus',
            ],
            'alasan' => 'Dua entri sama-sama rebus; kueri tidak menyebut ras atau kampung.',
            'keputusan' => 'diterima',
        ],
    ],

];
