<?php

namespace Tests\Feature;

use App\Exceptions\GeminiException;
use App\Services\GeminiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Verifikasi kontrak pemanggilan Gemini: parameter Tabel 4.16, payload empat
 * blok Bab 4.5.1, dan penanganan respons yang tidak sesuai skema.
 */
class GeminiServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'kunci-uji',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
    }

    /**
     * Teks JSON yang sah menurut Tabel 4.17.
     */
    private function validJson(): string
    {
        return json_encode([
            'response_type' => 'recommendation',
            'assistant_message' => 'Berikut menu harian Anda.',
            'meals' => [
                [
                    'meal_time' => 'pagi',
                    'items' => [
                        ['tkpi_food_id' => 1, 'portion_gram' => 200, 'estimated_energy_kcal' => 360],
                        ['tkpi_food_id' => 173, 'portion_gram' => 100, 'estimated_energy_kcal' => 251],
                    ],
                ],
                ['meal_time' => 'siang', 'items' => []],
                ['meal_time' => 'malam', 'items' => []],
            ],
        ]);
    }

    private function fakeSuccess(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $this->validJson()]]],
                ]],
            ]),
        ]);
    }

    public function test_payload_memakai_parameter_persis_tabel_4_16(): void
    {
        $this->fakeSuccess();

        (new GeminiService())->recommendMenu([], 'Buatkan menu satu hari', 2946.13, '[ID:1] Nasi (Serealia) = 180.00 kkal/100g');

        Http::assertSent(function (Request $request) {
            $config = $request['generationConfig'];
            $schema = $config['responseSchema'];

            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent'
                && $request->hasHeader('x-goog-api-key', 'kunci-uji')
                && $config['temperature'] === 0.2
                && $config['topP'] === 0.95
                && $config['seed'] === 42
                && $config['maxOutputTokens'] === 8192
                && $config['responseMimeType'] === 'application/json'
                && $schema['required'] === ['response_type', 'assistant_message', 'meals']
                && $schema['properties']['response_type']['enum'] === ['recommendation', 'explanation']
                && $schema['properties']['meals']['items']['properties']['meal_time']['enum'] === ['pagi', 'siang', 'malam'];
        });
    }

    public function test_riwayat_dipetakan_ke_peran_model_dan_pesan_terbaru_memuat_tdee_dan_konteks(): void
    {
        $this->fakeSuccess();

        (new GeminiService())->recommendMenu(
            [
                ['role' => 'user', 'content' => 'Halo'],
                ['role' => 'assistant', 'content' => 'Halo juga'],
            ],
            'Buatkan menu',
            2946.13,
            '[ID:1] Nasi (Serealia) = 180.00 kkal/100g',
        );

        Http::assertSent(function (Request $request) {
            $contents = $request['contents'];

            $this->assertCount(3, $contents);
            $this->assertSame('user', $contents[0]['role']);
            $this->assertSame('model', $contents[1]['role']);

            $last = $contents[2]['parts'][0]['text'];
            $this->assertStringContainsString('2946.13 kkal', $last);
            $this->assertStringContainsString('[ID:1] Nasi', $last);
            $this->assertStringContainsString('Buatkan menu', $last);

            $this->assertStringContainsString('systemInstruction', json_encode($request->data()));

            return true;
        });
    }

    public function test_respons_sah_dikembalikan_sebagai_array(): void
    {
        $this->fakeSuccess();

        $result = (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');

        $this->assertSame('recommendation', $result['response_type']);
        $this->assertSame('pagi', $result['meals'][0]['meal_time']);
        $this->assertSame(1, $result['meals'][0]['items'][0]['tkpi_food_id']);
    }

    public function test_respons_http_gagal_melempar_gemini_exception(): void
    {
        Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);

        $this->expectException(GeminiException::class);
        (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
    }

    public function test_koneksi_timeout_melempar_gemini_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->expectException(GeminiException::class);
        (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
    }

    public function test_teks_bukan_json_melempar_gemini_exception(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'ini bukan json']]]]],
            ]),
        ]);

        $this->expectException(GeminiException::class);
        (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
    }

    public function test_json_tanpa_kunci_wajib_melempar_gemini_exception(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [[
                    'text' => json_encode(['response_type' => 'recommendation']),
                ]]]]],
            ]),
        ]);

        $this->expectException(GeminiException::class);
        (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
    }

    public function test_kunci_api_kosong_tidak_memanggil_api(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::CONFIG, $e->errorType);
            Http::assertNothingSent();
        }
    }

    public function test_status_429_dipetakan_ke_tipe_429(): void
    {
        Http::fake(['*' => Http::response(['error' => 'quota'], 429)]);

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::HTTP_429, $e->errorType);
            $this->assertSame(429, $e->httpStatus);
            $this->assertTrue($e->isRateLimited());
        }
    }

    public function test_status_5xx_dipetakan_dari_status_asli(): void
    {
        Http::fake(['*' => Http::response(['error' => 'x'], 503)]);

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::HTTP_5XX, $e->errorType);
            $this->assertSame(503, $e->httpStatus);
        }
    }

    public function test_status_4xx_selain_429_dipetakan(): void
    {
        Http::fake(['*' => Http::response(['error' => 'x'], 400)]);

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::HTTP_4XX, $e->errorType);
            $this->assertSame(400, $e->httpStatus);
        }
    }

    public function test_timeout_ditandai_timeout(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds'));

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::TIMEOUT, $e->errorType);
            $this->assertNull($e->httpStatus);
        }
    }

    public function test_koneksi_putus_ditandai_jaringan(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::JARINGAN, $e->errorType);
        }
    }

    public function test_keluaran_bukan_json_ditandai_json_invalid(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'ini bukan json']]]]],
            ]),
        ]);

        try {
            (new GeminiService())->recommendMenu([], 'Buatkan menu', 2000, '[ID:1] Nasi');
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::JSON_INVALID, $e->errorType);
        }
    }

    /**
     * Profil P01 dari Lampiran B.
     *
     * @return array{gender: string, age: int, weight_kg: float, height_cm: float, activity_level: string}
     */
    private function profilP01(): array
    {
        return [
            'gender' => 'male',
            'age' => 22,
            'weight_kg' => 65.0,
            'height_cm' => 170.0,
            'activity_level' => 'light',
        ];
    }

    private function fakeLooseJson(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [[
                    'text' => "```json\n".json_encode([
                        'assistant_message' => 'Menu sehari.',
                        'total_energi_kcal' => 2100,
                        'meals' => [
                            ['meal_time' => 'pagi', 'items' => [
                                ['nama_bahan' => 'Nasi', 'berat_gram' => 150, 'estimasi_energi_kcal' => 270],
                            ]],
                            ['meal_time' => 'siang', 'items' => []],
                            ['meal_time' => 'malam', 'items' => []],
                        ],
                    ])."\n```",
                ]]]]],
            ]),
        ]);
    }

    public function test_kondisi_1_tanpa_tdee_dan_tanpa_skema(): void
    {
        $this->fakeLooseJson();

        $hasil = (new GeminiService())->recommendWithoutTkpi($this->profilP01());

        $this->assertSame('Menu sehari.', $hasil['assistant_message']);
        $this->assertCount(3, $hasil['meals']);

        Http::assertSent(function (Request $request) {
            $config = $request['generationConfig'];
            $text = $request['contents'][0]['parts'][0]['text'];

            return ! array_key_exists('responseSchema', $config)
                && ! array_key_exists('responseMimeType', $config)
                && $config['temperature'] === 0.2
                && $config['topP'] === 0.95
                && $config['seed'] === 42
                && $config['maxOutputTokens'] === 8192
                && ! str_contains($text, 'TDEE')
                && str_contains($text, 'laki-laki')
                && str_contains($text, '65.00 kg');
        });
    }

    public function test_kondisi_2_instruksi_sama_hanya_menambah_tdee(): void
    {
        $this->fakeLooseJson();

        (new GeminiService())->recommendWithoutTkpi($this->profilP01(), 2491.62);

        Http::assertSent(function (Request $request) {
            $text = $request['contents'][0]['parts'][0]['text'];

            return str_contains($text, 'TDEE): 2491.62 kkal')
                && $request['systemInstruction']['parts'][0]['text'] === config('prompt-uji.system_instruksi');
        });

        // Instruksi sistem tidak berubah antar kondisi.
        $this->assertStringNotContainsString('TKPI', config('prompt-uji.system_instruksi'));
        $this->assertStringNotContainsString('ID', config('prompt-uji.system_instruksi'));
    }

    public function test_kondisi_1_dan_2_memakai_teks_sistem_yang_sama(): void
    {
        $this->fakeLooseJson();

        (new GeminiService())->recommendWithoutTkpi($this->profilP01());
        (new GeminiService())->recommendWithoutTkpi($this->profilP01(), 2491.62);

        $sistem = Http::recorded()->map(fn (array $pair) => $pair[0]['systemInstruction']['parts'][0]['text']);

        $this->assertCount(2, $sistem);
        $this->assertSame($sistem[0], $sistem[1]);
    }

    public function test_respons_kondisi_1_tanpa_meals_ditolak(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"assistant_message":"x"}']]]]],
            ]),
        ]);

        try {
            (new GeminiService())->recommendWithoutTkpi($this->profilP01());
            $this->fail('Seharusnya melempar GeminiException.');
        } catch (GeminiException $e) {
            $this->assertSame(GeminiException::JSON_INVALID, $e->errorType);
        }
    }

    public function test_respons_mentah_terakhir_tersedia_untuk_arsip(): void
    {
        $this->fakeLooseJson();

        $service = new GeminiService();
        $service->recommendWithoutTkpi($this->profilP01());

        $this->assertStringContainsString('assistant_message', (string) $service->lastRawResponse());
    }
}
