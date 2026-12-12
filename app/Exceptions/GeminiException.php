<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kegagalan pemanggilan Gemini yang sudah "aman" untuk ditampilkan ke
 * pengguna. Pesan aslinya tetap dicatat ke log oleh pemanggil, sedangkan
 * pesan pada exception ini berbahasa Indonesia dan tidak memuat detail teknis.
 */
class GeminiException extends RuntimeException
{
}
