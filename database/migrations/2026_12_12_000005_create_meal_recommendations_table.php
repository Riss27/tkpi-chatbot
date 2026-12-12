<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Header paket rekomendasi menu harian yang sudah divalidasi backend
 * (Tabel 4.13 Bab 4). Relasinya 1:0..1 ke chat_messages: tidak setiap
 * balasan asisten menghasilkan paket menu, tapi satu pesan maksimal
 * punya satu paket menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_recommendations', function (Blueprint $table) {
            $table->id();

            // Pesan asisten pemilik kartu menu ini. UNIQUE menegakkan
            // kardinalitas 1:0..1 pada level basis data.
            $table->foreignId('chat_message_id')
                ->unique()
                ->constrained('chat_messages')
                ->cascadeOnDelete();

            // Profil yang menjadi acuan target energi saat menu dibuat.
            $table->foreignId('user_profile_id')
                ->constrained('user_profiles')
                ->cascadeOnDelete();

            // Target TDEE saat rekomendasi dibangkitkan, disalin agar nilai
            // historis tidak berubah bila profil diperbarui.
            $table->decimal('target_tdee_kcal', 8, 2);

            // Hasil hitung ulang deterministik backend, bukan angka LLM.
            $table->decimal('total_energy_kcal', 8, 2);

            // Selisih energi: total_energy_kcal - target_tdee_kcal.
            $table->decimal('energy_diff_kcal', 8, 2);

            // Caloric Compliance Rate dalam persen, rumus (4.6) Bab 4.
            $table->decimal('ccr_percent', 5, 2);

            // true bila CCR >= 90% (selisih masih dalam toleransi +-10% TDEE).
            $table->boolean('is_compliant');

            // Berapa kali auto-retry terjadi (ID tidak valid / CCR kurang).
            $table->unsignedTinyInteger('retry_count')->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_recommendations');
    }
};
