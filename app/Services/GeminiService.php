<?php

namespace App\Services;

use App\Exceptions\GeminiException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien Google Gemini API untuk penyusunan menu (Bab 4.5.1-4.5.2).
 *
 * Layanan ini hanya bertugas mengirim prompt dan memastikan bentuk respons
 * sesuai kontrak JSON. Nilai gizi yang dikembalikan model TIDAK dipercaya;
 * pada Prototipe 1 angka estimasi model hanya dicatat untuk audit.
 */
class GeminiService
{
    /**
     * Parameter pembangkitan persis Tabel 4.16 Bab 4. Jangan diubah tanpa
     * memperbarui dokumen skripsi dan docs/catatan-implementasi.md.
     */
    private const TEMPERATURE = 0.2;

    private const TOP_P = 0.95;

    private const SEED = 42;

    private const MAX_OUTPUT_TOKENS = 8192;

    /**
     * Batas waktu satu permintaan. Percakapan harus terasa responsif
     * (NFR-01), jadi permintaan yang menggantung tidak dibiarkan.
     */
    private const TIMEOUT_SECONDS = 60;

    /**
     * Dua nilai response_type yang sah menurut Tabel 4.17.
     */
    private const RESPONSE_TYPES = ['recommendation', 'explanation'];

    /**
     * Teks mentah respons terakhir yang diterima dari API. Dipakai perintah
     * pengujian Bab 5 untuk menyimpan `responses/<run_id>.json` apa adanya,
     * tanpa mengolah ulang.
     */
    private ?string $lastRawResponse = null;

    /** Menandai apakah pemanggilan parseLooseJson() terakhir perlu membersihkan format mentah. */
    private bool $lastJsonRescued = false;

    /** Respons mentah dari pemanggilan terakhir; null bila belum ada. */
    public function lastRawResponse(): ?string
    {
        return $this->lastRawResponse;
    }

    /** Apakah JSON terakhir diselamatkan setelah pembersihan pagar/teks luar. */
    public function lastJsonRescued(): bool
    {
        return $this->lastJsonRescued;
    }

    /**
     * Minta susunan menu harian ke Gemini.
     *
     * @param  array<int, array{role: string, content: string}>  $history  8 pesan terakhir sebelum pesan terbaru.
     * @param  string  $userMessage  Permintaan terbaru pengguna.
     * @param  float  $tdeeKcal  Target energi harian hasil hitung backend.
     * @param  string  $context  Daftar kandidat pangan dari RagService.
     * @param  string|null  $correction  Umpan balik korektif saat auto-retry; null pada permintaan pertama.
     * @return array{response_type: string, assistant_message: string, meals: array<int, array{meal_time: string, items: array<int, array{tkpi_food_id: int, portion_gram: float, estimated_energy_kcal: float}>}>}
     *
     * @throws GeminiException
     */
    public function recommendMenu(array $history, string $userMessage, float $tdeeKcal, string $context, ?string $correction = null): array
    {
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $this->systemInstruction()]],
            ],
            'contents' => $this->contents($history, $userMessage, $tdeeKcal, $context, $correction),
            'generationConfig' => [
                'temperature' => self::TEMPERATURE,
                'topP' => self::TOP_P,
                'seed' => self::SEED,
                'maxOutputTokens' => self::MAX_OUTPUT_TOKENS,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->responseSchema(),
            ],
        ];

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            config('services.gemini.model'),
        );

        $response = $this->send($url, $payload);

        return $this->parseResponse($response->json('candidates.0.content.parts.0.text'));
    }

    /**
     * Kirim payload tanpa responseSchema/responseMimeType (dipakai untuk
     * Kondisi 1 dan 2 pengujian Bab 5).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws GeminiException
     */
    public function sendWithoutSchema(string $url, array $payload): Response
    {
        return $this->send($url, $payload);
    }

    /**
     * Kirim payload ke Gemini dan petakan kegagalan ke GeminiException
     * bertipe. Status HTTP asli disimpan pada exception agar perintah
     * pengujian dapat membedakan 429, 5xx, timeout, dan koneksi putus.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws GeminiException
     */
    private function send(string $url, array $payload): Response
    {
        $apiKey = config('services.gemini.key');
        if (blank($apiKey)) {
            throw GeminiException::config();
        }

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($url, $payload);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Gemini: koneksi gagal.', ['message' => $e->getMessage()]);

            // cURL error 28 = operasi melewati batas waktu; selebihnya
            // dianggap gangguan jaringan (DNS, koneksi ditolak, putus).
            throw str_contains($e->getMessage(), 'cURL error 28')
                || str_contains($e->getMessage(), 'timed out')
                ? GeminiException::timeout($e)
                : GeminiException::network($e);
        }

        // Bukti mentah untuk lampiran Bab 5. Header tidak ikut disimpan
        // sehingga API key tidak pernah tertulis ke disk.
        $this->recordEvidence($payload, $response->status(), $response->body());
        $this->lastRawResponse = $response->body();

        if ($response->failed()) {
            Log::error('Gemini: respons gagal.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw GeminiException::http($response->status());
        }

        return $response;
    }

    /**
     * Kondisi 1 dan 2 pengujian Bab 5: permintaan tanpa akses TKPI dan tanpa
     * `response_schema`. Parameter pembangkitan sama persis dengan sistem
     * usulan; hanya isi prompt yang berbeda.
     *
     * @param  array{gender: string, age: int, weight_kg: float, height_cm: float, activity_level: string, tdee_kcal?: float|null}  $profil
     * @return array<string, mixed> Keluaran JSON model apa adanya setelah diperiksa bentuk luarnya.
     *
     * @throws GeminiException
     */
    public function recommendWithoutTkpi(array $profil, ?float $tdeeKcal = null): array
    {
        $barisTdee = $tdeeKcal === null
            ? ''
            : strtr(config('prompt-uji.baris_tdee'), [':tdee' => number_format($tdeeKcal, 2, '.', '')]);

        $text = strtr(config('prompt-uji.permintaan'), [
            ':jenis_kelamin' => config('prompt-uji.label_jenis_kelamin.'.$profil['gender']),
            ':usia' => (string) $profil['age'],
            ':berat' => number_format((float) $profil['weight_kg'], 2, '.', ''),
            ':tinggi' => number_format((float) $profil['height_cm'], 2, '.', ''),
            ':aktivitas' => config('prompt-uji.label_aktivitas.'.$profil['activity_level']),
            ':baris_tdee' => $barisTdee,
        ]);

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => config('prompt-uji.system_instruksi')]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $text]]],
            ],
            'generationConfig' => [
                'temperature' => self::TEMPERATURE,
                'topP' => self::TOP_P,
                'seed' => self::SEED,
                'maxOutputTokens' => self::MAX_OUTPUT_TOKENS,
            ],
        ];

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            config('services.gemini.model'),
        );

        $response = $this->send($url, $payload);

        return $this->parseLooseJson($response->json('candidates.0.content.parts.0.text'));
    }

    /**
     * Periksa bentuk luar keluaran Kondisi 1/2 yang diminta melalui instruksi
     * prompt. Hanya `meals` yang diwajibkan; isi tiap butir dibaca perintah
     * pengujian dan tidak ditafsirkan di sini.
     *
     * @return array<string, mixed>
     *
     * @throws GeminiException
     */
    public function parseLooseJson(?string $text): array
    {
        $this->lastJsonRescued = false;
        $raw = (string) $text;
        $trimmed = trim($raw);

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded) && isset($decoded['meals']) && is_array($decoded['meals'])) {
            return $decoded;
        }

        // Coba bersihkan pagar markdown dan/atau ambil blok objek JSON terluar.
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $trimmed) ?? $trimmed;
        $cleaned = trim($cleaned);

        $decodedCleaned = json_decode($cleaned, true);
        if (! is_array($decodedCleaned)) {
            $firstBrace = strpos($cleaned, '{');
            $lastBrace = strrpos($cleaned, '}');
            if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                $candidateJson = substr($cleaned, $firstBrace, $lastBrace - $firstBrace + 1);
                $decodedCleaned = json_decode($candidateJson, true);
            }
        }

        if (is_array($decodedCleaned) && isset($decodedCleaned['meals']) && is_array($decodedCleaned['meals'])) {
            $this->lastJsonRescued = true;

            return $decodedCleaned;
        }

        Log::error('Gemini: keluaran Kondisi 1/2 tidak sesuai bentuk.', ['raw' => $text]);

        throw GeminiException::invalidJson('meals tidak ditemukan');
    }

    /**
     * Aturan perilaku model (system_instruction) sesuai Bab 4.5.1 poin 1-3.
     */
    private function systemInstruction(): string
    {
        return <<<'TEXT'
Anda adalah asisten penyusun menu makan harian berbahasa Indonesia untuk orang dewasa sehat.

Aturan wajib:
1. Pilih bahan pangan HANYA dari daftar kandidat TKPI ber-ID yang diberikan pada pesan pengguna. Jangan menambahkan bahan di luar daftar, jangan mengarang nama bahan, dan jangan mengarang nilai kalori.
2. Untuk permintaan menu (response_type "recommendation"), susun tepat tiga waktu makan: "pagi", "siang", dan "malam". Setiap waktu makan minimal dua bahan. Gunakan berat porsi bersih dalam gram yang realistis sehingga jumlah energi seluruh bahan mendekati target TDEE pengguna (toleransi ±10%).
3. Isi estimated_energy_kcal dengan taksiran energi item tersebut sesuai porsi yang Anda tentukan.
4. Untuk permintaan penjelasan menu yang sudah ada, gunakan response_type "explanation" dengan meals berisi array kosong dan jelaskan pada assistant_message.
5. Tolak dengan sopan, memakai response_type "explanation" dan meals kosong, apabila pengguna meminta hal di luar cakupan: diet medis atau penyakit tertentu, pengaturan alergi/pantangan makanan spesifik, atau saran klinis. Ingatkan bahwa sistem hanya menyusun menu berdasarkan kebutuhan energi harian orang dewasa sehat.
6. Seluruh assistant_message ditulis dalam bahasa Indonesia yang komunikatif dan ringkas.
TEXT;
    }

    /**
     * Susun blok contents: riwayat (sliding window) lalu pesan terbaru yang
     * sudah dilengkapi target TDEE dan daftar kandidat (blok 3 dan 4 Bab 4.5.1).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, parts: array<int, array{text: string}>}>
     */
    private function contents(array $history, string $userMessage, float $tdeeKcal, string $context, ?string $correction): array
    {
        $contents = [];

        foreach ($history as $message) {
            $contents[] = [
                // Gemini hanya mengenal dua peran: "user" dan "model".
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $message['content']]],
            ];
        }

        $text = "Target energi harian (TDEE): ".number_format($tdeeKcal, 2, '.', '')." kkal\n\n"
            ."Kandidat pangan TKPI yang boleh dipakai:\n{$context}\n\n"
            ."Permintaan pengguna:\n{$userMessage}";

        // Auto-retry: hasil sebelumnya ditolak sistem, jadi model menerima
        // daftar kesalahan konkret sebelum menyusun ulang jawabannya.
        if ($correction !== null) {
            $text .= "\n\nKoreksi wajib dari sistem:\n{$correction}";
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $text]],
        ];

        return $contents;
    }

    /**
     * Skema keluaran JSON persis Tabel 4.17 Bab 4.
     *
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'response_type' => [
                    'type' => 'STRING',
                    'enum' => self::RESPONSE_TYPES,
                ],
                'assistant_message' => ['type' => 'STRING'],
                'meals' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'meal_time' => [
                                'type' => 'STRING',
                                'enum' => ['pagi', 'siang', 'malam'],
                            ],
                            'items' => [
                                'type' => 'ARRAY',
                                'items' => [
                                    'type' => 'OBJECT',
                                    'properties' => [
                                        // ID numerik tkpi_foods.id, bukan kode TKPI.
                                        'tkpi_food_id' => ['type' => 'INTEGER'],
                                        'portion_gram' => ['type' => 'NUMBER'],
                                        'estimated_energy_kcal' => ['type' => 'NUMBER'],
                                    ],
                                    'required' => ['tkpi_food_id', 'portion_gram', 'estimated_energy_kcal'],
                                ],
                            ],
                        ],
                        'required' => ['meal_time', 'items'],
                    ],
                ],
            ],
            'required' => ['response_type', 'assistant_message', 'meals'],
        ];
    }

    /**
     * Ubah teks JSON dari model menjadi array yang bentuknya sudah diperiksa.
     *
     * Yang diperiksa di sini hanya BENTUK respons (kunci wajib dan nilai enum).
     * Keberadaan tkpi_food_id di database sengaja tidak diperiksa pada
     * Prototipe 1 — itu bagian MenuValidationService di Prototipe 2.
     *
     * @return array{response_type: string, assistant_message: string, meals: array<int, mixed>}
     *
     * @throws GeminiException
     */
    private function parseResponse(?string $text): array
    {
        $decoded = json_decode((string) $text, true);

        $valid = is_array($decoded)
            && in_array($decoded['response_type'] ?? null, self::RESPONSE_TYPES, true)
            && is_string($decoded['assistant_message'] ?? null)
            && is_array($decoded['meals'] ?? null);

        if (! $valid) {
            Log::error('Gemini: keluaran tidak sesuai skema.', ['raw' => $text]);
            throw GeminiException::invalidJson('keluaran tidak sesuai skema');
        }

        return $decoded;
    }

    /**
     * Simpan permintaan dan respons mentah sebagai bukti pengujian Bab 5.
     *
     * Tidak dijalankan saat unit/feature test agar tidak memenuhi disk dengan
     * respons palsu.
     *
     * @param  array<string, mixed>  $payload
     */
    private function recordEvidence(array $payload, int $status, string $body): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $directory = storage_path('app/private/bukti-prototipe-1');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $stamp = now()->format('Ymd-His-u');
        file_put_contents(
            "{$directory}/{$stamp}-request.json",
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );
        file_put_contents(
            "{$directory}/{$stamp}-response-{$status}.json",
            $body,
        );
    }
}
