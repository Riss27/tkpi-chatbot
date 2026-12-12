<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris bahan pangan pada kartu menu, sudah tervalidasi ke tabel
 * tkpi_foods. Nilai energi yang dipakai UI adalah calculated_energy_kcal.
 */
class MealRecommendationItem extends Model
{
    protected $fillable = [
        'meal_recommendation_id',
        'tkpi_food_id',
        'meal_time',
        'portion_gram',
        'llm_claimed_energy_kcal',
        'calculated_energy_kcal',
    ];

    protected function casts(): array
    {
        return [
            'portion_gram' => 'decimal:2',
            'llm_claimed_energy_kcal' => 'decimal:2',
            'calculated_energy_kcal' => 'decimal:2',
        ];
    }

    /** Paket menu induk. */
    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(MealRecommendation::class, 'meal_recommendation_id');
    }

    /** Data pangan resmi TKPI yang dirujuk item ini. */
    public function tkpiFood(): BelongsTo
    {
        return $this->belongsTo(TkpiFood::class);
    }
}
