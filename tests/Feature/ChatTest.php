<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Pengujian black-box UC-02 Prototipe 1: alur lengkap sampai kartu menu,
 * termasuk perilaku saat model mengembalikan ID pangan yang tidak ada.
 */
class ChatTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '9f1c2a34-5b6d-4e7f-8a90-b1c2d3e4f506';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        config([
            'services.gemini.key' => 'kunci-uji',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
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
            'tdee_kcal' => 2946.13,
        ]);
    }

    private function actingAsVisitor(): static
    {
        return $this->withSession(['session_token' => self::TOKEN]);
    }

    /**
     * Bungkus satu menu (dua item pagi) menjadi respons Gemini palsu.
     */
    private function fakeGemini(string $type, array $meals): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [[
                    'text' => json_encode([
                        'response_type' => $type,
                        'assistant_message' => 'Berikut rekomendasi untuk Anda.',
                        'meals' => $meals,
                    ]),
                ]]]]],
            ]),
        ]);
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

    public function test_respons_rekomendasi_tersimpan_dan_tampil(): void
    {
        $profile = $this->profile();
        $this->fakeGemini('recommendation', [
            ['meal_time' => 'pagi', 'items' => [
                // ID nyata, sehingga foreign key lolos.
                ['tkpi_food_id' => $this->nasiId(), 'portion_gram' => 200, 'estimated_energy_kcal' => 360],
            ]],
            ['meal_time' => 'siang', 'items' => []],
            ['meal_time' => 'malam', 'items' => []],
        ]);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect('/chat');

        $assistant = ChatMessage::where('role', 'assistant')->sole();
        $this->assertSame('Berikut rekomendasi untuk Anda.', $assistant->content);

        $recommendation = MealRecommendation::sole();
        $this->assertSame($profile->id, $recommendation->user_profile_id);
        // Prototipe 1: total dan CCR masih dari estimasi LLM.
        $this->assertSame(360.0, (float) $recommendation->total_energy_kcal);
        $this->assertSame(1, $recommendation->items()->count());

        // Dibaca dari props Inertia mentah agar tidak bergantung pada
        // keberadaan berkas komponen React (diuji di commit UI).
        $page = $this->actingAsVisitor()->get('/chat')->assertOk()->viewData('page');

        $this->assertSame('ChatPage', $page['component']);
        $this->assertSame('assistant', $page['props']['messages'][1]['role']);
        $this->assertSame(360.0, $page['props']['messages'][1]['recommendation']['total_energy_kcal']);
        $this->assertSame('pagi', $page['props']['messages'][1]['recommendation']['meals'][0]['meal_time']);
    }

    public function test_response_type_explanation_tidak_membuat_kartu_menu(): void
    {
        $this->profile();
        $this->fakeGemini('explanation', []);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Saya alergi udang'])
            ->assertRedirect('/chat')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ChatMessage::where('role', 'assistant')->count());
        $this->assertSame(0, MealRecommendation::count());
    }

    public function test_id_pangan_fiktif_membatalkan_seluruh_balasan(): void
    {
        $this->profile();
        Log::spy();

        $this->fakeGemini('recommendation', [
            ['meal_time' => 'pagi', 'items' => [
                ['tkpi_food_id' => $this->nasiId(), 'portion_gram' => 200, 'estimated_energy_kcal' => 360],
                // ID fiktif: tidak ada di tkpi_foods, FK harus menolak.
                ['tkpi_food_id' => 999999, 'portion_gram' => 100, 'estimated_energy_kcal' => 200],
            ]],
            ['meal_time' => 'siang', 'items' => []],
        ]);

        $this->actingAsVisitor()
            ->post('/chat', ['message' => 'Buatkan menu satu hari'])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Rollback: tidak ada pesan asisten, rekomendasi, maupun item.
        $this->assertSame(1, ChatMessage::count()); // hanya pesan pengguna
        $this->assertSame(0, MealRecommendation::count());
        $this->assertSame('user', ChatMessage::sole()->role);

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
            return $message === 'Chat: penyimpanan menu gagal.'
                && $context['tkpi_food_ids'] === [$this->nasiId(), 999999]
                && $context['total_ids'] === 2
                && $context['unknown_ids'] === 1;
        })->once();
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
        $this->fakeGemini('explanation', []);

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
