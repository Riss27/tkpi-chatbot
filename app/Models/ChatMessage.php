<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu pesan percakapan (dari pengguna atau asisten).
 * Pesan asisten bisa punya satu kartu menu; pesan penjelasan tidak punya.
 */
class ChatMessage extends Model
{
    protected $fillable = [
        'chat_session_id',
        'role',
        'content',
    ];

    /** Sesi tempat pesan ini berada. */
    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class);
    }

    /**
     * Kartu menu milik pesan ini (opsional).
     * Relasi 1:0..1 sesuai Tabel 4.8 nomor 3.
     */
    public function mealRecommendation(): HasOne
    {
        return $this->hasOne(MealRecommendation::class);
    }
}
