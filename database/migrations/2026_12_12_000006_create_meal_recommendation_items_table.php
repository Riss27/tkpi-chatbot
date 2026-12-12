<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian item pangan per waktu makan (Tabel 4.14 Bab 4).
 * Nilai yang ditampilkan ke pengguna selalu calculated_energy_kcal,
 * sedangkan llm_claimed_energy_kcal hanya untuk audit deviasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_recommendation_items', function (Blueprint $table) {
            $table->id();

            // Paket menu induk. Menghapus rekomendasi menghapus rinciannya.
            $table->foreignId('meal_recommendation_id')
                ->constrained('meal_recommendations')
                ->cascadeOnDelete();

            // Rujukan ke data pangan resmi TKPI. Tanpa cascade: master data
            // tidak boleh terhapus diam-diam saat ada item yang memakainya.
            $table->foreignId('tkpi_food_id')
                ->constrained('tkpi_foods');

            // Pembagian waktu makan harian.
            $table->enum('meal_time', ['pagi', 'siang', 'malam']);

            // Berat porsi bersih dalam gram (asumsi BDD 100%).
            $table->decimal('portion_gram', 6, 2);

            // Estimasi energi dari Gemini. Nullable karena hanya dipakai
            // untuk evaluasi deviasi, bukan nilai resmi.
            $table->decimal('llm_claimed_energy_kcal', 8, 2)->nullable();

            // Energi hasil hitung backend: (portion_gram / 100) * energy_kcal.
            $table->decimal('calculated_energy_kcal', 8, 2);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_recommendation_items');
    }
};
