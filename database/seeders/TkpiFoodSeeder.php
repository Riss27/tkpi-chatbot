<?php

namespace Database\Seeders;

use App\Models\TkpiFood;
use Illuminate\Database\Seeder;

/**
 * Mengimpor 200 bahan pangan terkurasi TKPI 2020 dari berkas CSV.
 * Sumber: database/data/tkpi_foods.csv (hasil kurasi Lampiran A).
 */
class TkpiFoodSeeder extends Seeder
{
    public function run(): void
    {
        $handle = fopen(database_path('data/tkpi_foods.csv'), 'r');
        fgetcsv($handle); // lewati baris header: kode,nama_pangan,kelompok,energi_kkal,bdd_persen

        $now = now();
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) < 5 || trim($line[0]) === '') {
                continue; // baris kosong di akhir berkas
            }

            $rows[] = [
                'tkpi_code' => trim($line[0]),
                'food_name' => trim($line[1]),
                'food_group' => trim($line[2]),
                'energy_kcal' => (float) $line[3],
                'bdd_percent' => (int) $line[4],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        fclose($handle);

        // upsert memakai tkpi_code sebagai kunci: menjalankan ulang seeder
        // akan memperbarui baris yang sama, bukan menggandakan 200 data.
        TkpiFood::upsert(
            $rows,
            ['tkpi_code'],
            ['food_name', 'food_group', 'energy_kcal', 'bdd_percent', 'updated_at'],
        );
    }
}
