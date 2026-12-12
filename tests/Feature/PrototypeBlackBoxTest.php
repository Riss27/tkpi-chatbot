<?php

namespace Tests\Feature;

use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengujian black-box Prototipe 1 (Tahap 6 Bab 3): memastikan alur dari
 * formulir profil sampai kartu menu benar-benar tersambung, dan format
 * keluaran yang disimpan sesuai kontrak.
 */
class PrototypeBlackBoxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        config(['services.gemini.key' => 'kunci-uji']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function mealsPayload(): array
    {
        $ids = TkpiFood::query()->limit(6)->pluck('id');

        return [
            ['meal_time' => 'pagi', 'items' => [
                ['tkpi_food_id' => $ids[0], 'portion_gram' => 150, 'estimated_energy_kcal' => 270],
                ['tkpi_food_id' => $ids[1], 'portion_gram' => 100, 'estimated_energy_kcal' => 120],
            ]],
            ['meal_time' => 'siang', 'items' => [
                ['tkpi_food_id' => $ids[2], 'portion_gram' => 200, 'estimated_energy_kcal' => 400],
                ['tkpi_food_id' => $ids[3], 'portion_gram' => 100, 'estimated_energy_kcal' => 180],
            ]],
            ['meal_time' => 'malam', 'items' => [
                ['tkpi_food_id' => $ids[4], 'portion_gram' => 200, 'estimated_energy_kcal' => 360],
                ['tkpi_food_id' => $ids[5], 'portion_gram' => 100, 'estimated_energy_kcal' => 150],
            ]],
        ];
    }

    private function fakeRecommendation(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [[
                    'text' => json_encode([
                        'response_type' => 'recommendation',
                        'assistant_message' => 'Menu disusun dari kandidat TKPI.',
                        'meals' => $this->mealsPayload(),
                    ]),
                ]]]]],
            ]),
        ]);
    }

    public function test_alur_profil_sampai_kartu_menu_tersambung(): void
    {
        // Tahap 1: pengguna mengisi profil lewat formulir.
        $this->post('/profile', [
            'age' => 30,
            'gender' => 'female',
            'weight_kg' => 55,
            'height_cm' => 160,
            'activity_level' => 'light',
        ])->assertRedirect('/chat');

        $profile = UserProfile::sole();
        $this->assertSame(1920.45, (float) $profile->tdee_kcal);

        // Tahap 2: permintaan menu dengan respons model yang sudah dipalsukan.
        $this->fakeRecommendation();
        $this->post('/chat', ['message' => 'Buatkan menu satu hari'])->assertRedirect('/chat');

        // Tahap 3: hasilnya tampil lengkap di halaman chat.
        $page = $this->get('/chat')->assertOk()->viewData('page');
        $recommendation = $page['props']['messages'][1]['recommendation'];

        $this->assertCount(3, $recommendation['meals']);
        $this->assertSame(['pagi', 'siang', 'malam'], array_column($recommendation['meals'], 'meal_time'));
        $this->assertSame(1480.0, $recommendation['total_energy_kcal']);
        // Selisih: 1480 - 1920.45; CCR masih dari estimasi model (Prototipe 1).
        $this->assertEqualsWithDelta(-440.45, $recommendation['energy_diff_kcal'], 0.01);
        $this->assertFalse($recommendation['is_compliant']);

        $this->assertSame(6, MealRecommendation::sole()->items()->count());
    }

    public function test_riwayat_dikirim_maksimal_delapan_pesan_sebelum_pesan_baru(): void
    {
        $this->post('/profile', [
            'age' => 30,
            'gender' => 'female',
            'weight_kg' => 55,
            'height_cm' => 160,
            'activity_level' => 'light',
        ]);

        $profile = UserProfile::sole();
        $session = $profile->chatSessions()->create([
            'session_token' => $profile->session_token,
            'title' => 'Sesi lama',
        ]);

        // 12 pesan lama; hanya 8 terakhir yang boleh ikut ke Gemini.
        for ($i = 1; $i <= 12; $i++) {
            $session->messages()->create([
                'role' => $i % 2 === 0 ? 'assistant' : 'user',
                'content' => "pesan-{$i}",
            ]);
        }

        $this->fakeRecommendation();
        $this->post('/chat', ['message' => 'pesan-baru']);

        Http::assertSent(function (Request $request) {
            $texts = collect($request['contents'])->map(fn ($content) => $content['parts'][0]['text']);

            // 8 pesan riwayat + 1 blok pesan terbaru.
            $this->assertCount(9, $texts);
            $this->assertFalse($texts->contains('pesan-4'));
            $this->assertTrue($texts->contains('pesan-5'));
            $this->assertStringContainsString('pesan-baru', $texts->last());
            // Pesan terbaru tidak boleh muncul dua kali.
            $this->assertSame(1, $texts->filter(fn ($text) => str_contains($text, 'pesan-baru'))->count());

            return true;
        });
    }
}
