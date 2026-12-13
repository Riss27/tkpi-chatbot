<?php

/**
 * Data uji pendahuluan Bab 3 (Tabel B-2, 58 butir dari P01-P05).
 *
 * Dipakai untuk memverifikasi FoodNameMatcher terhadap hasil yang sudah
 * dilaporkan di skripsi: 47 cocok (81,03%), 3 kemungkinan cocok, 5 tidak
 * ditemukan, 3 verifikasi manual.
 *
 * `status` adalah status menurut skripsi, bukan hasil matcher.
 */
return [
    ['profil' => 'P01', 'nama' => 'Oatmeal', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Susu sapi low fat', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Pisang', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Nasi merah', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Dada ayam fillet', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Minyak zaitun', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Brokoli dan wortel', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Kentang', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Ikan salmon', 'status' => 'Cocok'],
    ['profil' => 'P01', 'nama' => 'Selada dan tomat', 'status' => 'Tidak ditemukan'],
    ['profil' => 'P01', 'nama' => 'Minyak zaitun untuk olesan', 'status' => 'Cocok'],

    ['profil' => 'P02', 'nama' => 'Oat', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Susu rendah lemak', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Pisang ambon', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Nasi merah', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Dada ayam tanpa kulit', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Brokoli', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Minyak zaitun', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Ikan kakap', 'status' => 'Kemungkinan cocok'],
    ['profil' => 'P02', 'nama' => 'Kentang rebus', 'status' => 'Verifikasi manual'],
    ['profil' => 'P02', 'nama' => 'Wortel', 'status' => 'Cocok'],
    ['profil' => 'P02', 'nama' => 'Tahu putih', 'status' => 'Cocok'],

    ['profil' => 'P03', 'nama' => 'Oat', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Susu rendah lemak', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Pisang ambon', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Nasi merah', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Dada ayam', 'status' => 'Verifikasi manual'],
    ['profil' => 'P03', 'nama' => 'Brokoli', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Minyak zaitun', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Fillet ikan kakap', 'status' => 'Tidak ditemukan'],
    ['profil' => 'P03', 'nama' => 'Kentang', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Wortel', 'status' => 'Cocok'],
    ['profil' => 'P03', 'nama' => 'Tahu putih', 'status' => 'Cocok'],

    ['profil' => 'P04', 'nama' => 'Oatmeal', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Susu rendah lemak', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Buah pisang', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Nasi merah', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Dada ayam panggang', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Brokoli', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Minyak zaitun untuk menumis', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Fillet ikan kakap', 'status' => 'Tidak ditemukan'],
    ['profil' => 'P04', 'nama' => 'Kentang rebus', 'status' => 'Verifikasi manual'],
    ['profil' => 'P04', 'nama' => 'Wortel', 'status' => 'Cocok'],
    ['profil' => 'P04', 'nama' => 'Minyak wijen', 'status' => 'Tidak ditemukan'],

    ['profil' => 'P05', 'nama' => 'Oatmeal', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Dada ayam suwir', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Telur ayam rebus', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Minyak wijen', 'status' => 'Tidak ditemukan'],
    ['profil' => 'P05', 'nama' => 'Nasi merah', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Dada ayam bakar', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Brokoli', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Tahu putih', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Minyak zaitun untuk masak', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Kentang', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Fillet ikan dori panggang', 'status' => 'Kemungkinan cocok'],
    ['profil' => 'P05', 'nama' => 'Susu rendah lemak (untuk kentang tumbuk)', 'status' => 'Kemungkinan cocok'],
    ['profil' => 'P05', 'nama' => 'Wortel', 'status' => 'Cocok'],
    ['profil' => 'P05', 'nama' => 'Buncis', 'status' => 'Cocok'],
];
