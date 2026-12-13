<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use App\Services\MenuValidationService;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Pengujian black-box UC-02 Prototipe 2: alur lengkap sampai kartu menu,
 * termasuk validasi ID, hitung ulang energi, CCR, dan auto-retry.
 */
class ChatTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '9f1c2a34-5b6d-4e7f-8a90-b1c2d3e4f506';

    private const TDEE = 2946.13;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        config([
            'services.gemini.key' => 'kunci-uji',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        // Enam pangan pertama dipakai sebagai kandidat tetap di seluruh tes.
        $this->fakeCandidates($this->candidateFoods()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    private function profile(): UserProfile
    {
        return UserProfile::create([
            'session_token' => self::TOKEN,
            'age' => 25,
            'gender' => 'male',
            'weight_kg' => 65,
            'height_cm' => 170,
            'activity_level' => 'moderate',
            'pal_factor' => 1.85,
            'bmr_kcal' => 1592.50,
            'tdee_kcal' => self::TDEE,
        ]);
    }

    private function actingAsVisitor(): static
    {
        return $this->withSession(['session_token' => self::TOKEN]);
    }

    /**
     * @return Collection<int, TkpiFood>
     */
    private function candidateFoods(): Collection
    {
        return TkpiFood::query()->orderBy('id')->limit(6)->get();
    }

    /**
     * Susun menu sah: tiga waktu makan, dua bahan per waktu, gramasi dihitung
     * agar total energi mendekati TDEE ($scale < 1 membuatnya jauh di bawah).
     *
     * @return array<int, array<string, mixed>>
     */
    private function validMeals(float $scale = 1.0, ?Collection $foods = null): array
    {
        $foods = $foods ?? $this->candidateFoods();
        $perItem = (self::TDEE * $scale) / $foods->count();

        $items = $foods->map(fn (TkpiFood $food) => [
            'tkpi_food_id' => (int) $food->id,
            'portion_gram' => round($perItem / (float) $food->energy_kcal * 100, 2),
            // Klaim model sengaja salah: tidak boleh dipakai sebagai angka tampilan.
            'estimated_energy_kcal' => 9999,
        ])->values()->all();

        return [
            ['meal_time' => 'pagi', 'items' => [$items[0], $items[1]]],
            ['meal_time' => 'siang', 'items' => [$items[2], $items[3]]],
            ['meal_time' => 'malam', 'items' => [$items[4], $items[5]]],
        ];
    }

    /**
     * Total energi menurut rumus backend: (gram / 100) * kkal per 100 g.
     *
     * @param  array<int, array<string, mixed>>  $meals
     */
    private function expectedTotal(array $meals): float
    {
        $foods = $this->candidateFoods()->keyBy('id');
        $total = 0.0;

        foreach ($meals as $meal) {
            foreach ($meal['items'] as $item) {
                $food = $foods->get($item['tkpi_food_id']);
                $total += round($item['portion_gram'] / 100 * (float) $food->energy_kcal, 2);
            }
        }

        return round($total, 2);
    }

    /**
     * Bungkus satu menu menjadi respons Gemini palsu.
     *
     * @param  array<int, array<string, mixed>>  $meals
     * @return array<string, mixed>
     */
    private function geminiBody(string $type, array $meals): array
    {
        return [
            'candidates' => [['content' => ['parts' => [[
                'text' => json_encode([
                    'response_type' => $type,
                    'assistant_message' => 'Berikut rekomendasi untuk Anda.',
                    'meals' => $meals,
                ]),
            ]]]]],
        ];
    }

    private function nasiId(): int
    {
        return (int) TkpiFood::where('tkpi_code', 'AP0001')->value('id');
    }

    public function test_foreign_key_benar_benar_aktif_pada_koneksi_tes(): void
    {
        // Tanpa ini, tes ID fiktif bisa lulus palsu karena SQLite mengabaikan FK.
        $this->assertSame(1, (int) DB::select('PRAGMA foreign_keys')[0]->foreign_keys);
    }

    public function test_tanpa_profil_diarahkan_ke_halaman_profil(): void
    {
        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu'])
            ->assertRedirect('/profile')
            ->assertSessionHas('error');

        $this->assertSame(0, ChatMessage::count());
    }

    public function test_energi_dihitung_ulang_dari_tkpi_dan_ccr_disimpan(): void
    {
        $profile = $this->profile();
        $meals = $this->validMeals();

        Http::fake(['*' => Http::response($this->geminiBody('recommendation', $meals))]);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $expected = $this->expectedTotal($meals);

        $recommendation = MealRecommendation::sole();
        $this->assertSame($profile->id, $recommendation->user_profile_id);
        $this->assertSame($expected, (float) $recommendation->total_energy_kcal);
        $this->assertSame(round($expected - self::TDEE, 2), (float) $recommendation->energy_diff_kcal);
        $this->assertGreaterThanOrEqual(90.0, (float) $recommendation->ccr_percent);
        $this->assertTrue($recommendation->is_compliant);
        $this->assertSame(0, $recommendation->retry_count);
        $this->assertSame(6, $recommendation->items()->count());

        // Klaim model hanya diaudit, bukan dipakai.
        $item = $recommendation->items()->first();
        $this->assertSame(9999.0, (float) $item->llm_claimed_energy_kcal);
        $this->assertNotSame(9999.0, (float) $item->calculated_energy_kcal);

        // Satu panggilan saja: tidak ada retry pada keluaran yang sah.
        Http::assertSentCount(1);
    }

    public function test_kartu_menu_dibaca_dari_props_inertia(): void
    {
        $this->profile();
        $meals = $this->validMeals();

        Http::fake(['*' => Http::response($this->geminiBody('recommendation', $meals))]);
        $this->actingAsVisitor()->post('/chat', ['message' => 'Buatkan menu satu hari']);

        $page = $this->actingAsVisitor()->get('/chat')->assertOk()->viewData('page');

        $this->assertSame('ChatPage', $page['component']);
        $this->assertSame('assistant', $page['props']['messages'][1]['role']);
        $this->assertSame(
            $this->expectedTotal($meals),
            $page['props']['messages'][1]['recommendation']['total_energy_kcal'],
        );
        $this->assertSame(
            ['pagi', 'siang', 'malam'],
            array_column($page['props']['messages'][1]['recommendation']['meals'], 'meal_time'),
        );
        // Yang tampil adalah hitungan TKPI, bukan 9999 dari model.
        $this->assertNotSame(
            9999.0,
            $page['props']['messages'][1]['recommendation']['meals'][0]['items'][0]['energy_kcal'],
        );
    }

    public function test_response_type_explanation_tidak_membuat_kartu_menu(): void
    {
        $this->profile();

        Http::fake(['*' => Http::response($this->geminiBody('explanation', []))]);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Saya alergi udang'])
            ->assertRedirect('/chat')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ChatMessage::where('role', 'assistant')->count());
        $this->assertSame(0, MealRecommendation::count());
    }

    public function test_id_fiktif_diretry_dengan_umpan_balik_lalu_ditolak(): void
    {
        $this->profile();
        Log::spy();

        $meals = $this->validMeals();
        // ID fiktif: tidak ada di tkpi_foods.
        $meals[0]['items'][0]['tkpi_food_id'] = 999999;

        // Tiga respons identik salah: percobaan awal + 2 retry ID.
        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $meals))
            ->push($this->geminiBody('recommendation', $meals))
            ->push($this->geminiBody('recommendation', $meals))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Rollback: hanya pesan pengguna yang tersimpan.
        $this->assertSame(1, ChatMessage::count());
        $this->assertSame('user', ChatMessage::sole()->role);
        $this->assertSame(0, MealRecommendation::count());

        // Batas retry dihormati: tidak ada percobaan tanpa henti.
        Http::assertSentCount(3);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
            return $message === 'Chat: respons ditolak setelah retry ID habis.'
                && $context['total_ids'] === 6
                && in_array(999999, $context['unknown_ids'], true);
        })->once();
    }

    public function test_umpan_balik_koreksi_memuat_id_yang_salah(): void
    {
        $this->profile();

        $bad = $this->validMeals();
        $bad[0]['items'][0]['tkpi_food_id'] = 999999;
        $good = $this->validMeals();

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $bad))
            ->push($this->geminiBody('recommendation', $good))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $this->assertSame(1, MealRecommendation::sole()->retry_count);
        Http::assertSentCount(2);

        // Permintaan kedua memuat daftar ID salah sebagai koreksi.
        $second = Http::recorded()[1][0];
        $text = collect($second['contents'])->last()['parts'][0]['text'];
        $this->assertStringContainsString('Koreksi wajib dari sistem', $text);
        $this->assertStringContainsString('999999', $text);
    }

    public function test_id_di_luar_kandidat_ditolak_dan_diretry(): void
    {
        $this->profile();

        $candidateIds = $this->candidateFoods()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $outsider = (int) TkpiFood::whereNotIn('id', $candidateIds)->value('id');

        $bad = $this->validMeals();
        $bad[1]['items'][0]['tkpi_food_id'] = $outsider;

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $bad))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $this->assertSame(1, MealRecommendation::sole()->retry_count);

        $second = Http::recorded()[1][0];
        $text = collect($second['contents'])->last()['parts'][0]['text'];
        $this->assertStringContainsString((string) $outsider, $text);
    }

    public function test_waktu_makan_kurang_dari_dua_bahan_memicu_retry(): void
    {
        $this->profile();

        $bad = $this->validMeals();
        $bad[2]['items'] = [$bad[2]['items'][0]];

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $bad))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $this->assertSame(1, MealRecommendation::sole()->retry_count);

        $second = Http::recorded()[1][0];
        $text = collect($second['contents'])->last()['parts'][0]['text'];
        $this->assertStringContainsString('kurang dari dua bahan', $text);
    }

    public function test_ccr_di_bawah_ambang_diretry_dengan_umpan_balik_kuantitatif(): void
    {
        $this->profile();

        // Porsi hanya 50% target -> CCR jauh di bawah 90%.
        $low = $this->validMeals(scale: 0.5);

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $low))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $recommendation = MealRecommendation::sole();
        $this->assertSame(1, $recommendation->retry_count);
        $this->assertTrue($recommendation->is_compliant);
        Http::assertSentCount(2);

        $second = Http::recorded()[1][0];
        $text = collect($second['contents'])->last()['parts'][0]['text'];
        $this->assertStringContainsString('CCR minimal yang diterima adalah 90%', $text);
        $this->assertStringContainsString(number_format(self::TDEE, 2, '.', ''), $text);
    }

    public function test_ccr_awal_dicatat_dari_percobaan_pertama_sebelum_retry(): void
    {
        $this->profile();

        $low = $this->validMeals(scale: 0.5);

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $low))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $recommendation = MealRecommendation::sole();

        // ccr_awal = CCR respons pertama (50% target), bukan hasil retry.
        $awal = $this->expectedTotal($low) / self::TDEE;
        $this->assertSame(round((1 - abs(1 - $awal)) * 100, 2), (float) $recommendation->initial_ccr_percent);
        $this->assertLessThan(90.0, (float) $recommendation->initial_ccr_percent);
        $this->assertGreaterThanOrEqual(90.0, (float) $recommendation->ccr_percent);
        $this->assertNotEquals(
            (float) $recommendation->initial_ccr_percent,
            (float) $recommendation->ccr_percent,
        );
    }

    public function test_penghitung_retry_service_terbaca_setelah_permintaan(): void
    {
        $this->profile();

        // Instance yang sama dipakai controller, sehingga command pengujian
        // dapat membaca pemecahan retry tanpa kolom basis data baru.
        $service = new MenuValidationService();
        $this->app->instance(MenuValidationService::class, $service);

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $this->validMeals(scale: 0.5)))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $this->assertSame(0, $service->idRetryCount());
        $this->assertSame(1, $service->ccrRetryCount());
        $this->assertSame(1, $service->totalRetries());
        $this->assertSame(1, MealRecommendation::sole()->retry_count);
    }

    public function test_ccr_awal_sama_dengan_ccr_akhir_bila_tanpa_retry(): void
    {
        $this->profile();

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $recommendation = MealRecommendation::sole();

        $this->assertSame(0, $recommendation->retry_count);
        $this->assertSame(
            (float) $recommendation->ccr_percent,
            (float) $recommendation->initial_ccr_percent,
        );
    }

    public function test_ccr_tetap_di_luar_toleransi_tetap_disimpan_dengan_penanda(): void
    {
        $this->profile();

        // Kedua respons tetap 50% target; hanya satu retry CCR diizinkan.
        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $this->validMeals(scale: 0.5)))
            ->push($this->geminiBody('recommendation', $this->validMeals(scale: 0.5)))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $recommendation = MealRecommendation::sole();
        $this->assertFalse($recommendation->is_compliant);
        $this->assertSame(1, $recommendation->retry_count);
        $this->assertLessThan(90.0, (float) $recommendation->ccr_percent);
        // SR-09: menu tetap tampil walau di luar toleransi.
        $this->assertSame(6, $recommendation->items()->count());
        Http::assertSentCount(2);
    }

    public function test_batas_percobaan_gemini_tidak_melebihi_empat_panggilan(): void
    {
        $this->profile();

        // 2 retry ID + 1 retry CCR = 4 panggilan; percobaan kelima tidak boleh ada.
        $bad = $this->validMeals();
        $bad[0]['items'][0]['tkpi_food_id'] = 999999;
        $low = $this->validMeals(scale: 0.5);

        Http::fakeSequence()
            ->push($this->geminiBody('recommendation', $bad))
            ->push($this->geminiBody('recommendation', $bad))
            ->push($this->geminiBody('recommendation', $low))
            ->push($this->geminiBody('recommendation', $low))
            ->push($this->geminiBody('recommendation', $this->validMeals()))
            ->whenEmpty(Http::response([], 500));

        $this->actingAsVisitor()->post('/chat', ['message' => 'Buatkan menu satu hari']);

        Http::assertSentCount(4);

        // Retry ke-4 tetap disimpan (SR-09) dengan catatan 3 percobaan ulang.
        $recommendation = MealRecommendation::sole();
        $this->assertSame(3, $recommendation->retry_count);
        $this->assertFalse($recommendation->is_compliant);
    }

    public function test_gemini_gagal_tidak_menyimpan_balasan_palsu(): void
    {
        $this->profile();
        Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(1, ChatMessage::count());
        $this->assertSame(0, MealRecommendation::count());
    }

    public function test_judul_sesi_diambil_dari_pesan_pertama(): void
    {
        $profile = $this->profile();
        Http::fake(['*' => Http::response($this->geminiBody('explanation', []))]);

        $this->actingAsVisitor()->post('/chat', ['message' => 'Buatkan menu satu hari']);

        $this->assertSame(
            'Buatkan menu satu hari',
            $profile->chatSessions()->sole()->title,
        );
    }

    public function test_pesan_kosong_ditolak_validasi(): void
    {
        $this->profile();

        $this->actingAsVisitor()
            ->post('/chat', ['message' => ''])
            ->assertSessionHasErrors('message');
    }
}
