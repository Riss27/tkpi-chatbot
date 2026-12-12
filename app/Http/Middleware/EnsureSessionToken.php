<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memberi setiap pengunjung satu token sesi anonim berbentuk UUID.
 *
 * Sistem ini tidak memakai autentikasi (SR-01), tetapi profil gizi dan
 * riwayat chat tetap harus diikat ke satu browser. Token disimpan di Laravel
 * Session sekaligus di cookie agar tidak hilang saat session kedaluwarsa.
 */
class EnsureSessionToken
{
    /**
     * Nama cookie yang menyimpan token sesi.
     */
    public const COOKIE_NAME = 'tkpi_session';

    /**
     * Masa berlaku cookie dalam menit (satu tahun).
     */
    public const COOKIE_MINUTES = 60 * 24 * 365;

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->session()->get('session_token')
            ?? $request->cookie(self::COOKIE_NAME);

        // Token yang ada di cookie bisa saja rusak/berubah bentuk; hanya UUID
        // yang diterima supaya tidak jadi kunci baris profil sembarangan.
        if (! is_string($token) || ! Str::isUuid($token)) {
            $token = (string) Str::uuid();
        }

        $request->session()->put('session_token', $token);
        $request->attributes->set('session_token', $token);

        // httpOnly: tidak bisa dibaca JavaScript. sameSite lax: tetap terkirim
        // saat pengguna membuka tautan ke aplikasi dari situs lain.
        Cookie::queue(self::COOKIE_NAME, $token, self::COOKIE_MINUTES, httpOnly: true);

        return $next($request);
    }
}
