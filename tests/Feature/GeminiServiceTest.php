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
        } catch (GeminiException) {
            Http::assertNothingSent();
        }
    }
}
