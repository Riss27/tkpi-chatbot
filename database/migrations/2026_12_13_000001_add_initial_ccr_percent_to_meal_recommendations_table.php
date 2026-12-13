<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CCR percobaan pertama sebelum auto-retry gramasi (kolom `ccr_awal` pada
 * kontrak ekspor Fase 4).
 *
 * `ccr_percent` yang sudah ada tetap menjadi CCR akhir yang dilaporkan.
 * Nilai ini nullable karena menu yang lolos pada percobaan pertama memang
 * hanya punya satu angka.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_recommendations', function (Blueprint $table) {
            $table->decimal('initial_ccr_percent', 5, 2)
                ->nullable()
                ->after('ccr_percent');
        });
    }

    public function down(): void
    {
        Schema::table('meal_recommendations', function (Blueprint $table) {
            $table->dropColumn('initial_ccr_percent');
        });
    }
};
