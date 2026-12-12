<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu sesi percakapan. Dipakai panel riwayat pada ChatPage (UC-04).
 */
class ChatSession extends Model
{
    protected $fillable = [
        'user_profile_id',
        'session_token',
        'title',
    ];

    /** Pemilik sesi. */
    public function userProfile(): BelongsTo
    {
        return $this->belongsTo(UserProfile::class);
    }

    /** Seluruh pesan pada sesi ini, urut kronologis. */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }
}
