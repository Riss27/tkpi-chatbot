<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu butir bahan pangan terkurasi TKPI 2020.
 * Tabel master ini tidak bergantung pada tabel lain; semua nilai energi
 * rekomendasi menu dihitung dari kolom energy_kcal di sini.
 */
class TkpiFood extends Model
{
    // Ditulis eksplisit: penebakan otomatis Eloquent menghasilkan "tkpi_food".
    protected $table = 'tkpi_foods';

    protected $fillable = [
        'tkpi_code',
        'food_name',
        'food_group',
        'energy_kcal',
        'bdd_percent',
    ];

    protected function casts(): array
    {
        return [
            // decimal:2 agar hasil baca konsisten "180.00", bukan float mentah.
            'energy_kcal' => 'decimal:2',
            'bdd_percent' => 'integer',
        ];
    }

    /** Semua item menu yang merujuk pangan ini. */
    public function recommendationItems(): HasMany
    {
        return $this->hasMany(MealRecommendationItem::class);
    }
}
