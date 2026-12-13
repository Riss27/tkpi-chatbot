<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Kegagalan pemanggilan Gemini yang sudah "aman" untuk ditampilkan ke
 * pengguna. Pesan aslinya tetap dicatat ke log oleh pemanggil, sedangkan
 * pesan pada exception ini berbahasa Indonesia dan tidak memuat detail teknis.
 *
 * `errorType` dipakai sebagai kolom `error_type` pada ekspor pengujian Bab 5.
 * Nilainya harus berasal dari status nyata, bukan dari tebakan atas teks pesan.
 */
class GeminiException extends RuntimeException
{
    /** API key kosong atau model tidak dikonfigurasi. */
    public const CONFIG = 'config';

    /** Koneksi putus / DNS gagal / koneksi ditolak. */
    public const JARINGAN = 'jaringan';

    /** Permintaan melewati batas waktu. */
    public const TIMEOUT = 'timeout';

    /** HTTP 429: kuota atau laju permintaan terlampaui. */
    public const HTTP_429 = 'http_429';

    /** HTTP 4xx selain 429. */
    public const HTTP_4XX = 'http_4xx';

    /** HTTP 5xx: kesalahan di sisi penyedia. */
    public const HTTP_5XX = 'http_5xx';

    /** Respons 200 tetapi isinya bukan JSON sesuai bentuk yang diminta. */
    public const JSON_INVALID = 'json_invalid';

    /**
     * @param  int|null  $httpStatus  Status HTTP asli bila kegagalan berasal dari respons.
     */
    public function __construct(
        string $message,
        public readonly string $errorType,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function config(string $message = 'Layanan rekomendasi belum dikonfigurasi.'): self
    {
        return new self($message, self::CONFIG);
    }

    public static function network(Throwable $previous): self
    {
        return new self(
            'Layanan rekomendasi tidak merespons. Silakan coba lagi.',
            self::JARINGAN,
            null,
            $previous,
        );
    }

    public static function timeout(Throwable $previous): self
    {
        return new self(
            'Layanan rekomendasi melewati batas waktu. Silakan coba lagi.',
            self::TIMEOUT,
            null,
            $previous,
        );
    }

    /** Petakan status HTTP nyata ke tipe kegagalan. */
    public static function http(int $status): self
    {
        $type = match (true) {
            $status === 429 => self::HTTP_429,
            $status >= 500 => self::HTTP_5XX,
            default => self::HTTP_4XX,
        };

        return new self(
            $status === 429
                ? 'Kuota layanan rekomendasi sedang penuh. Silakan coba lagi beberapa saat.'
                : 'Layanan rekomendasi sedang bermasalah. Silakan coba lagi.',
            $type,
            $status,
        );
    }

    public static function invalidJson(?string $reason = null): self
    {
        return new self(
            'Format rekomendasi tidak dikenali. Silakan coba lagi.',
            self::JSON_INVALID,
            null,
            $reason === null ? null : new RuntimeException($reason),
        );
    }

    public function isRateLimited(): bool
    {
        return $this->errorType === self::HTTP_429;
    }
}
