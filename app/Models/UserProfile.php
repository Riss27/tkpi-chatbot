<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Profil antropometri + hasil BMR/TDEE, diikat ke session_token UUID.
 * Satu token = satu profil; menyimpan ulang profil berarti update baris
 * yang sama, bukan membuat profil baru (UC-01 skenario alternatif 4).
 */
class UserProfile extends Model
{
    protected $fillable = [
        'session_token',
        'age',
        'gender',
        'weight_kg',
        'height_cm',
        'activity_level',
        'pal_factor',
        'bmr_kcal',
        'tdee_kcal',
    ];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'weight_kg' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'pal_factor' => 'decimal:2',
            'bmr_kcal' => 'decimal:2',
            'tdee_kcal' => 'decimal:2',
        ];
    }

    /** Sesi percakapan milik profil ini. */
    public function chatSessions(): HasMany
    {
        return $this->hasMany(ChatSession::class);
    }

    /** Paket menu yang pernah dibangkitkan dengan target energi profil ini. */
    public function mealRecommendations(): HasMany
    {
        return $this->hasMany(MealRecommendation::class);
    }
}
