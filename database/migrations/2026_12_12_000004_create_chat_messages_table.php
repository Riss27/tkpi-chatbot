<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat pesan percakapan (Tabel 4.12 Bab 4).
 * Dipakai juga sebagai sumber sliding window 6-10 pesan terakhir yang
 * dikirim ulang ke Gemini pada permintaan lanjutan (UC-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();

            // Sesi tempat pesan berada. Menghapus sesi menghapus pesannya.
            $table->foreignId('chat_session_id')
                ->constrained('chat_sessions')
                ->cascadeOnDelete();

            // user = pesan pengguna, assistant = balasan sistem/Gemini.
            $table->enum('role', ['user', 'assistant']);

            // Teks pesan atau narasi penjelasan menu. TEXT karena narasi
            // asisten bisa panjang (penjelasan + penolakan topik).
            $table->text('content');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
