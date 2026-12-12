<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel master 200 bahan pangan terkurasi TKPI 2020 (Tabel 4.9 Bab 4).
 * Satu-satunya sumber nilai energi yang sahih di sistem ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tkpi_foods', function (Blueprint $table) {
            // ID numerik internal. Inilah nilai yang dikirim ke Gemini sebagai
            // `tkpi_food_id` pada prompt dan divalidasi balik ke MySQL.
            $table->id();

            // Kode resmi TKPI dari Panganku.org (contoh: AP0001). Unik supaya
            // seeder bersifat idempotent dan tidak ada data pangan ganda.
            $table->string('tkpi_code', 10)->unique();

            // Nama baku bahan pangan sesuai TKPI 2020.
            $table->string('food_name', 150);

            // Kelompok pangan (12 kategori TKPI). Di-index karena RagService
            // memfilter kandidat berdasarkan kolom ini.
            $table->string('food_group', 60)->index();

            // Kandungan energi per 100 gram BDD (kkal).
            $table->decimal('energy_kcal', 7, 2);

            // Persentase Bagian yang Dapat Dimakan (0-100). Hanya metadata:
            // porsi menu diasumsikan berat bersih BDD 100%.
            $table->unsignedTinyInteger('bdd_percent');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tkpi_foods');
    }
};
