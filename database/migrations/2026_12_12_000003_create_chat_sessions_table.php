<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi percakapan chatbot milik satu profil (Tabel 4.11 Bab 4).
 * Satu profil bisa punya banyak sesi; tiap sesi memuat banyak pesan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();

            // Pemilik sesi. Bila profil dihapus, sesinya ikut terhapus.
            $table->foreignId('user_profile_id')
                ->constrained('user_profiles')
                ->cascadeOnDelete();

            // Salinan token UUID untuk mempercepat kueri riwayat sesi aktif
            // tanpa harus join ke user_profiles lebih dulu.
            $table->char('session_token', 36)->index();

            // Judul ringkas sesi, diambil dari potongan pesan pertama pengguna.
            $table->string('title', 120);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_sessions');
    }
};
