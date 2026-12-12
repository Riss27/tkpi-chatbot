<?php

namespace Tests\Feature;

use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian black-box UC-01: batas validasi form dan penyimpanan profil.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $override = []): array
    {
        return array_merge([
            'age' => 25,
            'gender' => 'male',
            'weight_kg' => 65,
            'height_cm' => 170,
            'activity_level' => 'moderate',
        ], $override);
    }

    public function test_halaman_profil_dapat_dibuka(): void
    {
        $this->get('/profile')->assertOk();
    }

    public function test_profil_tersimpan_dengan_bmr_dan_tdee_benar(): void
    {
        $this->post('/profile', $this->validPayload())->assertRedirect('/profile');

        $profile = UserProfile::sole();
        $this->assertSame(1592.50, (float) $profile->bmr_kcal);
        $this->assertSame(2946.13, (float) $profile->tdee_kcal);
        $this->assertSame(1.85, (float) $profile->pal_factor);
    }

    public function test_simpan_ulang_tidak_menggandakan_profil(): void
    {
        $this->post('/profile', $this->validPayload());
        $this->post('/profile', $this->validPayload(['weight_kg' => 70]));

        $this->assertSame(1, UserProfile::count());
        $this->assertSame(70.0, (float) UserProfile::sole()->weight_kg);
    }

    public function test_batas_usia_ditolak_dan_diterima(): void
    {
        $this->post('/profile', $this->validPayload(['age' => 18]))
            ->assertSessionHasErrors('age');
        $this->post('/profile', $this->validPayload(['age' => 65]))
            ->assertSessionHasErrors('age');

        $this->post('/profile', $this->validPayload(['age' => 19]))->assertSessionHasNoErrors();
        $this->post('/profile', $this->validPayload(['age' => 64]))->assertSessionHasNoErrors();
    }

    public function test_batas_berat_dan_tinggi_ditolak(): void
    {
        $this->post('/profile', $this->validPayload(['weight_kg' => 29.99]))
            ->assertSessionHasErrors('weight_kg');
        $this->post('/profile', $this->validPayload(['weight_kg' => 250.01]))
            ->assertSessionHasErrors('weight_kg');
        $this->post('/profile', $this->validPayload(['height_cm' => 99.99]))
            ->assertSessionHasErrors('height_cm');
        $this->post('/profile', $this->validPayload(['height_cm' => 250.01]))
            ->assertSessionHasErrors('height_cm');
    }

    public function test_nilai_enum_di_luar_pilihan_ditolak(): void
    {
        $this->post('/profile', $this->validPayload(['gender' => 'other']))
            ->assertSessionHasErrors('gender');
        $this->post('/profile', $this->validPayload(['activity_level' => 'extreme']))
            ->assertSessionHasErrors('activity_level');

        $this->assertSame(0, UserProfile::count());
    }

    public function test_profil_terpisah_per_token_sesi(): void
    {
        $this->post('/profile', $this->validPayload());
        $firstToken = session('session_token');

        // Simulasi pengunjung lain: token sesi diganti sebelum menyimpan.
        $this->withSession(['session_token' => '11111111-1111-4111-8111-111111111111'])
            ->post('/profile', $this->validPayload(['weight_kg' => 80]));

        $this->assertSame(2, UserProfile::count());
        $this->assertNotNull(UserProfile::where('session_token', $firstToken)->first());
    }
}
