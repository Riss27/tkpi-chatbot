<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ringkasan satu paket rekomendasi menu harian tervalidasi.
 * Angka di sini selalu hasil hitung backend, bukan keluaran Gemini.
 */
class MealRecommendation extends Model
{
    protected $fillable = [
        'chat_message_id',
        'user_profile_id',
        'target_tdee_kcal',
        'total_energy_kcal',
        'energy_diff_kcal',
        'ccr_percent',
        'initial_ccr_percent',
        'is_compliant',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'target_tdee_kcal' => 'decimal:2',
            'total_energy_kcal' => 'decimal:2',
            'energy_diff_kcal' => 'decimal:2',
            'ccr_percent' => 'decimal:2',
            'initial_ccr_percent' => 'decimal:2',
            'is_compliant' => 'boolean',
            'retry_count' => 'integer',
        ];
    }

    /** Pesan asisten yang menampilkan kartu menu ini. */
    public function chatMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class);
    }

    /** Profil yang menjadi acuan target energi. */
    public function userProfile(): BelongsTo
    {
        return $this->belongsTo(UserProfile::class);
    }

    /** Rincian pangan untuk pagi, siang, malam. */
    public function items(): HasMany
    {
        return $this->hasMany(MealRecommendationItem::class);
    }
}
