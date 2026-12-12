<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil antropometri pengguna beserta hasil BMR/TDEE (Tabel 4.10 Bab 4).
 * Sistem tidak memakai autentikasi, jadi profil diikat ke session_token UUID
 * yang disimpan pada Laravel Session dan Cookie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();

            // Token UUID sesi anonim. Unik karena satu sesi browser hanya
            // punya satu profil; proses simpan berikutnya meng-update baris ini.
            $table->char('session_token', 36)->unique();

            // Usia dewasa dalam tahun, dibatasi 19-64 oleh validasi FormRequest.
            $table->unsignedTinyInteger('age');

            // Jenis kelamin penentu konstanta Mifflin-St Jeor (+5 / -161).
            $table->enum('gender', ['male', 'female']);

            // Berat badan (kg) dan tinggi badan (cm). DECIMAL(5,2) cukup untuk
            // rentang 30,00-250,00 sesuai Tabel 4.6.
            $table->decimal('weight_kg', 5, 2);
            $table->decimal('height_cm', 5, 2);

            // Kategori aktivitas fisik harian pengguna.
            $table->enum('activity_level', ['light', 'moderate', 'heavy']);

            // Faktor PAL (1.55 / 1.85 / 2.20) dan hasil hitung deterministik
            // backend. Disimpan agar riwayat TDEE saat menu dibuat tetap utuh
            // walau profil diubah kemudian.
            $table->decimal('pal_factor', 3, 2);
            $table->decimal('bmr_kcal', 8, 2);
            $table->decimal('tdee_kcal', 8, 2);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
