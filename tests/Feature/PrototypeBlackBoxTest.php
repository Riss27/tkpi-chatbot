<?php

namespace Tests\Feature;

use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengujian black-box Prototipe 2 (Tahap 6 Bab 3): memastikan alur dari
 * formulir profil sampai kartu menu tervalidasi benar-benar tersambung, dan
 * format keluaran yang disimpan sesuai kontrak.
 */
class PrototypeBlackBoxTest extends TestCase
{
    use RefreshDatabase;

    /** TDEE hasil formulir pada tes ini (perempuan, 30 th, 55 kg, 160 cm, ringan). */
    private const TDEE = 1920.45;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        config(['services.gemini.key' => 'kunci-uji']);
        $this->fakeCandidates($this->foods()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * @return Collection<int, TkpiFood>
     */
    private function foods(): Collection
    {
        return TkpiFood::query()->orderBy('id')->limit(6)->get();
    }

    /**
     * Menu tiga waktu makan dengan gramasi yang mendekati target TDEE.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mealsPayload(): array
    {
        $foods = $this->foods();
        $perItem = self::TDEE / $foods->count();

        $items = $foods->map(fn (TkpiFood $food) => [
            'tkpi_food_id' => (int) $food->id,
            'portion_gram' => round($perItem / (float) $food->energy_kcal * 100, 2),
            'estimated_energy_kcal' => 1,
        ])->values()->all();

        return [
            ['meal_time' => 'pagi', 'items' => [$items[0], $items[1]]],
            ['meal_time' => 'siang', 'items' => [$items[2], $items[3]]],
            ['meal_time' => 'malam', 'items' => [$items[4], $items[5]]],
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
        $this->assertSame(self::TDEE, (float) $profile->tdee_kcal);

        // Tahap 2: permintaan menu dengan respons model yang sudah dipalsukan.
        $meals = $this->mealsPayload();
        $this->fakeRecommendation();
        $this->post('/chat', ['message' => 'Buatkan menu satu hari'])->assertRedirect('/chat');

        // Tahap 3: hasilnya tampil lengkap di halaman chat.
        $page = $this->get('/chat')->assertOk()->viewData('page');
        $recommendation = $page['props']['messages'][1]['recommendation'];

        $this->assertCount(3, $recommendation['meals']);
        $this->assertSame(['pagi', 'siang', 'malam'], array_column($recommendation['meals'], 'meal_time'));

        // Angka yang tampil berasal dari hitung ulang TKPI, bukan klaim model.
        $foods = $this->foods()->keyBy('id');
        $expected = 0.0;
        foreach ($meals as $meal) {
            foreach ($meal['items'] as $item) {
                $expected += round($item['portion_gram'] / 100 * (float) $foods[$item['tkpi_food_id']]->energy_kcal, 2);
            }
        }
        $expected = round($expected, 2);

        $this->assertEqualsWithDelta($expected, $recommendation['total_energy_kcal'], 0.01);
        $this->assertEqualsWithDelta($expected - self::TDEE, $recommendation['energy_diff_kcal'], 0.01);
        $this->assertSame(0, $recommendation['retry_count']);
        $this->assertGreaterThanOrEqual(90.0, $recommendation['ccr_percent']);
        $this->assertTrue($recommendation['is_compliant']);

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

        // Pengguna membuka halaman chat (sesi terbaru terpilih), lalu mengirim pesan.
        $this->get('/chat')->assertOk();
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
