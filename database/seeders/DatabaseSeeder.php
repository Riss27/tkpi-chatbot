<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Satu-satunya data awal yang dibutuhkan sistem adalah master TKPI.
        // Tabel users/sessions tetap ada karena dipakai driver session Laravel.
        $this->call(TkpiFoodSeeder::class);
    }
}
