<?php

namespace Tests\Unit;

use App\Services\TdeeService;
use PHPUnit\Framework\TestCase;

/**
 * Verifikasi rumus BMR/TDEE (rumus 4.1-4.3 Bab 4) tanpa menyentuh basis data.
 */
class TdeeServiceTest extends TestCase
{
    private TdeeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new TdeeService();
    }

    public function test_pria_moderate_sesuai_contoh_bab_4(): void
    {
        // Contoh perhitungan Bab 4: pria 25 tahun, 65 kg, 170 cm, aktivitas sedang.
        $result = $this->service->calculate(25, 'male', 65, 170, 'moderate');

        $this->assertSame(1.85, $result['pal_factor']);
        $this->assertSame(1592.50, $result['bmr_kcal']);
        $this->assertSame(2946.13, $result['tdee_kcal']);
    }

    public function test_wanita_memakai_konstanta_minus_161(): void
    {
        // BMR = (10*55) + (6.25*160) - (5*30) - 161 = 1239
        $result = $this->service->calculate(30, 'female', 55, 160, 'light');

        $this->assertSame(1239.00, $result['bmr_kcal']);
        // 1239 x 1.55 = 1920.45
        $this->assertSame(1920.45, $result['tdee_kcal']);
    }

    public function test_seluruh_faktor_pal_sesuai_tabel_4_4(): void
    {
        $this->assertSame(1.55, $this->service->calculate(25, 'male', 65, 170, 'light')['pal_factor']);
        $this->assertSame(1.85, $this->service->calculate(25, 'male', 65, 170, 'moderate')['pal_factor']);
        $this->assertSame(2.20, $this->service->calculate(25, 'male', 65, 170, 'heavy')['pal_factor']);
    }

    public function test_tdee_adalah_bmr_kali_pal_tanpa_defisit_atau_surplus(): void
    {
        // Angka dipilih agar BMR jatuh tepat dua desimal (1370.25), sehingga
        // TDEE bisa dibandingkan langsung tanpa selisih pembulatan.
        $result = $this->service->calculate(40, 'female', 70, 165, 'heavy');

        $this->assertSame(1370.25, $result['bmr_kcal']);
        $this->assertSame(3014.55, $result['tdee_kcal']);
    }

    public function test_nilai_dibulatkan_dua_desimal(): void
    {
        $result = $this->service->calculate(19, 'female', 30.33, 100.11, 'light');

        // Hasil mentah punya banyak desimal; yang keluar harus dua desimal.
        $this->assertSame(round($result['bmr_kcal'], 2), $result['bmr_kcal']);
        $this->assertSame(round($result['tdee_kcal'], 2), $result['tdee_kcal']);
    }
}
