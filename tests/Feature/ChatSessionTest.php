<?php

namespace Tests\Feature;

use App\Models\ChatSession;
use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengujian UC-04: daftar riwayat sesi, pemilihan sesi, dan kepemilikan.
 */
class ChatSessionTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_A = '11111111-1111-4111-8111-111111111111';

    private const TOKEN_B = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        config(['services.gemini.key' => 'kunci-uji']);
        $this->fakeCandidates(TkpiFood::query()->orderBy('id')->limit(6)->pluck('id')->map(fn ($id) => (int) $id)->all());

        // Penolakan sopan: tidak memanggil validasi menu, cukup satu balasan.
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [[
                'text' => json_encode([
                    'response_type' => 'explanation',
                    'assistant_message' => 'Sistem hanya menyusun menu untuk dewasa sehat.',
                    'meals' => [],
                ]),
            ]]]]],
        ])]);
    }

    private function profile(string $token): UserProfile
    {
        return UserProfile::create([
            'session_token' => $token,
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

    private function sessionFor(UserProfile $profile, string $title): ChatSession
    {
        return $profile->chatSessions()->create([
            'session_token' => $profile->session_token,
            'title' => $title,
        ]);
    }

    public function test_tanpa_riwayat_menampilkan_keadaan_kosong(): void
    {
        $this->profile(self::TOKEN_A);

        $page = $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat')
            ->assertOk()
            ->viewData('page');

        $this->assertTrue($page['props']['hasProfile']);
        $this->assertSame([], $page['props']['sessions']);
        $this->assertSame([], $page['props']['messages']);
        $this->assertNull($page['props']['activeSessionId']);
    }

    public function test_daftar_sesi_hanya_milik_token_aktif(): void
    {
        $mine = $this->profile(self::TOKEN_A);
        $other = $this->profile(self::TOKEN_B);
        $this->sessionFor($mine, 'Sesi milik A');
        $this->sessionFor($other, 'Sesi milik B');

        $page = $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat')
            ->assertOk()
            ->viewData('page');

        $titles = array_column($page['props']['sessions'], 'title');
        $this->assertContains('Sesi milik A', $titles);
        $this->assertNotContains('Sesi milik B', $titles);
    }

    public function test_sesi_milik_pengunjung_lain_ditolak(): void
    {
        $this->profile(self::TOKEN_A);
        $other = $this->profile(self::TOKEN_B);
        $foreign = $this->sessionFor($other, 'Rahasia B');

        $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat/sesi/'.$foreign->id)
            ->assertForbidden();
    }

    public function test_sesi_yang_tidak_ada_menghasilkan_404(): void
    {
        $this->profile(self::TOKEN_A);

        $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat/sesi/999999')
            ->assertNotFound();
    }

    public function test_membuka_sesi_riwayat_memuat_pesan_dan_kartu_menu(): void
    {
        $profile = $this->profile(self::TOKEN_A);
        $old = $this->sessionFor($profile, 'Sesi lama');
        $old->messages()->create(['role' => 'user', 'content' => 'pesan lama']);
        $this->sessionFor($profile, 'Sesi baru');

        $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat/sesi/'.$old->id)
            ->assertRedirect('/chat');

        $page = $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat')
            ->assertOk()
            ->viewData('page');

        $this->assertSame($old->id, $page['props']['activeSessionId']);
        $this->assertSame('Sesi lama', $page['props']['sessionTitle']);
        $this->assertSame('pesan lama', $page['props']['messages'][0]['content']);
    }

    public function test_percakapan_baru_tidak_mewarisi_pesan_sesi_lama(): void
    {
        $profile = $this->profile(self::TOKEN_A);
        $old = $this->sessionFor($profile, 'Sesi lama');
        $old->messages()->create(['role' => 'user', 'content' => 'pesan lama']);

        $page = $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat?baru=1')
            ->assertOk()
            ->viewData('page');

        $this->assertSame([], $page['props']['messages']);
        $this->assertNull($page['props']['activeSessionId']);
    }

    public function test_pesan_baru_masuk_ke_sesi_yang_dipilih(): void
    {
        $profile = $this->profile(self::TOKEN_A);
        $first = $this->sessionFor($profile, 'Sesi pertama');
        $second = $this->sessionFor($profile, 'Sesi kedua');

        $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat/sesi/'.$second->id)
            ->assertRedirect('/chat');

        $this->withSession(['session_token' => self::TOKEN_A])
            ->post('/chat', ['message' => 'pesan untuk sesi kedua'])
            ->assertRedirect('/chat');

        $this->assertSame(0, $first->messages()->count());
        $this->assertSame(2, $second->messages()->count());
    }

    public function test_kirim_pesan_pertama_membuat_sesi_bernama_pesan_itu(): void
    {
        $profile = $this->profile(self::TOKEN_A);

        $this->withSession(['session_token' => self::TOKEN_A])
            ->post('/chat', ['message' => 'Menu untuk hari ini'])
            ->assertRedirect('/chat');

        $this->assertSame('Menu untuk hari ini', $profile->chatSessions()->sole()->title);
    }

    public function test_sesi_berisi_teks_saja_dirender_tanpa_kartu_menu(): void
    {
        $profile = $this->profile(self::TOKEN_A);
        $session = $this->sessionFor($profile, 'Penolakan');

        // Pengguna membuka dulu halaman chat, baru mengirim pesan.
        $this->withSession(['session_token' => self::TOKEN_A])->get('/chat')->assertOk();

        $this->withSession(['session_token' => self::TOKEN_A])
            ->post('/chat', ['message' => 'Saya diabetes, boleh diet khusus?'])
            ->assertRedirect('/chat');

        $page = $this->withSession(['session_token' => self::TOKEN_A])
            ->get('/chat')
            ->assertOk()
            ->viewData('page');

        $messages = $page['props']['messages'];
        $this->assertCount(2, $messages);
        $this->assertNull($messages[1]['recommendation']);
        $this->assertSame('assistant', $messages[1]['role']);
        $this->assertSame(0, MealRecommendation::count());
        $this->assertSame(2, $session->messages()->count());
    }
}
