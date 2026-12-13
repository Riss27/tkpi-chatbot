<?php

namespace Tests\Feature;

use App\Models\TkpiFood;
use App\Services\MenuValidationService;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian empat tahap validasi (Tabel 4.20 Bab 4) secara terpisah.
 */
class MenuValidationServiceTest extends TestCase
{
    use RefreshDatabase;

    private MenuValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TkpiFoodSeeder::class);
        $this->service = new MenuValidationService();
    }

    /**
     * Menu sah: tiga waktu makan, dua bahan per waktu, ID dari kandidat.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function meals(array $ids, float $portion = 100): array
    {
        return [
            ['meal_time' => 'pagi', 'items' => [
                ['tkpi_food_id' => $ids[0], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
                ['tkpi_food_id' => $ids[1], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
            ]],
            ['meal_time' => 'siang', 'items' => [
                ['tkpi_food_id' => $ids[2], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
                ['tkpi_food_id' => $ids[3], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
            ]],
            ['meal_time' => 'malam', 'items' => [
                ['tkpi_food_id' => $ids[4], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
                ['tkpi_food_id' => $ids[5], 'portion_gram' => $portion, 'estimated_energy_kcal' => 1],
            ]],
        ];
    }

    /**
     * @return array<int, int>
     */
    private function candidateIds(int $count = 6): array
    {
        return TkpiFood::query()->limit($count)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_struktur_lengkap_dengan_id_kandidat_dinyatakan_valid(): void
    {
        $ids = $this->candidateIds();

        $result = $this->service->validateStructureAndIds($this->meals($ids), $ids);

        $this->assertTrue($result['valid']);
        $this->assertSame(6, $result['total_ids']);
    }

    public function test_id_yang_tidak_ada_di_database_terdeteksi(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids);
        $meals[0]['items'][0]['tkpi_food_id'] = 999999;

        $result = $this->service->validateStructureAndIds($meals, $ids);

        $this->assertFalse($result['valid']);
        $this->assertSame([999999], $result['unknown_ids']);
        $this->assertSame([], $result['outside_candidate_ids']);
    }

    public function test_id_yang_ada_di_tkpi_tetapi_bukan_kandidat_terdeteksi(): void
    {
        $ids = $this->candidateIds();
        $outsider = (int) TkpiFood::whereNotIn('id', $ids)->value('id');
        $meals = $this->meals($ids);
        $meals[1]['items'][0]['tkpi_food_id'] = $outsider;

        $result = $this->service->validateStructureAndIds($meals, $ids);

        $this->assertFalse($result['valid']);
        $this->assertSame([], $result['unknown_ids']);
        $this->assertSame([$outsider], $result['outside_candidate_ids']);
    }

    public function test_waktu_makan_hilang_terdeteksi(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids);
        array_pop($meals); // buang "malam"

        $result = $this->service->validateStructureAndIds($meals, $ids);

        $this->assertFalse($result['valid']);
        $this->assertSame(['malam'], $result['missing_meal_times']);
    }

    public function test_waktu_makan_kurang_dari_dua_bahan_terdeteksi(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids);
        $meals[2]['items'] = [$meals[2]['items'][0]];

        $result = $this->service->validateStructureAndIds($meals, $ids);

        $this->assertFalse($result['valid']);
        $this->assertSame(['malam'], $result['short_meals']);
    }

    public function test_porsi_nol_atau_negatif_terdeteksi(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids);
        $meals[0]['items'][0]['portion_gram'] = 0;
        $meals[1]['items'][0]['portion_gram'] = -50;

        $result = $this->service->validateStructureAndIds($meals, $ids);

        $this->assertFalse($result['valid']);
        $this->assertCount(2, $result['invalid_portions']);
    }

    public function test_hitung_ulang_memakai_energi_tkpi_dan_mengabaikan_klaim_model(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids, 200);
        // Klaim model sengaja salah total; tidak boleh dipakai.
        foreach ($meals as &$meal) {
            foreach ($meal['items'] as &$item) {
                $item['estimated_energy_kcal'] = 9999;
            }
        }
        unset($meal, $item);

        $foods = TkpiFood::whereIn('id', $ids)->get()->keyBy('id');
        $expected = round(collect($foods)->sum(fn ($food) => 2 * (float) $food->energy_kcal), 2);

        $result = $this->service->recalculate($meals, $foods);

        $this->assertSame($expected, $result['total_kcal']);
        $this->assertSame(9999.0, $result['items'][0]['llm_claimed_energy_kcal']);
        $this->assertNotSame(9999.0, $result['items'][0]['calculated_energy_kcal']);
    }

    public function test_ccr_dan_selisih_dihitung_sesuai_rumus(): void
    {
        $result = $this->service->computeCcr(2895.90, 2946.13);

        $this->assertSame(-50.23, $result['energy_diff_kcal']);
        $this->assertSame(98.30, $result['ccr_percent']);
        $this->assertTrue($result['is_compliant']);
    }

    public function test_ambang_patuh_tepat_sembilan_puluh_persen(): void
    {
        // 90% dari 2000 = 1800 -> CCR tepat 90, harus patuh.
        $this->assertTrue($this->service->computeCcr(1800, 2000)['is_compliant']);
        $this->assertSame(90.0, $this->service->computeCcr(1800, 2000)['ccr_percent']);
        // 1799,99 -> CCR 89,9995 dibulatkan 90,00? Tidak: selisih 200,01/2000
        // = 10,0005%, jadi CCR 89,9995 -> 90,00 setelah pembulatan dua desimal.
        $this->assertFalse($this->service->computeCcr(1799, 2000)['is_compliant']);
    }

    public function test_umpan_balik_id_memuat_daftar_id_yang_salah(): void
    {
        $ids = $this->candidateIds();
        $meals = $this->meals($ids);
        $meals[0]['items'][0]['tkpi_food_id'] = 999999;

        $feedback = $this->service->buildIdFeedback(
            $this->service->validateStructureAndIds($meals, $ids),
        );

        $this->assertStringContainsString('999999', $feedback);
        $this->assertStringContainsString('tiga waktu makan', $feedback);
    }

    public function test_umpan_balik_ccr_memuat_angka_kuantitatif(): void
    {
        $feedback = $this->service->buildCcrFeedback(2500, 2000, 75);

        $this->assertStringContainsString('2500.00 kkal', $feedback);
        $this->assertStringContainsString('2000.00 kkal', $feedback);
        $this->assertStringContainsString('+500.00 kkal', $feedback);
        $this->assertStringContainsString('75.00%', $feedback);
        $this->assertStringContainsString('90%', $feedback);
    }

    public function test_ccr_pertama_dicatat_sebelum_retry_dan_tidak_ditimpa(): void
    {
        $this->service->resetRun();

        // Percobaan pertama: 2000 kkal dari target 2000 -> CCR 100.
        $this->service->computeCcr(2000.0, 2000.0);
        $this->assertSame(100.0, $this->service->initialCcrPercent());

        // Retry: 1500 kkal -> CCR 75. CCR awal tidak boleh berubah.
        $retry = $this->service->computeCcr(1500.0, 2000.0);
        $this->assertSame(75.0, $retry['ccr_percent']);
        $this->assertSame(100.0, $this->service->initialCcrPercent());
    }

    public function test_reset_run_mengosongkan_ccr_awal(): void
    {
        $this->service->computeCcr(1500.0, 2000.0);
        $this->assertSame(75.0, $this->service->initialCcrPercent());

        $this->service->resetRun();

        $this->assertNull($this->service->initialCcrPercent());
    }

    public function test_penghitung_retry_id_dan_ccr_dipisah_dan_dibatasi(): void
    {
        $this->service->resetRun();

        $this->assertSame(0, $this->service->idRetryCount());
        $this->assertSame(0, $this->service->ccrRetryCount());

        $this->service->recordIdRetry();
        $this->service->recordIdRetry();
        $this->assertSame(2, $this->service->idRetryCount());
        $this->assertFalse($this->service->canRetryIds(), 'Batas 2 retry ID harus berhenti di dua.');

        $this->service->recordCcrRetry();
        $this->assertSame(1, $this->service->ccrRetryCount());
        $this->assertFalse($this->service->canRetryCcr(), 'Batas 1 retry CCR harus berhenti di satu.');

        $this->assertSame(3, $this->service->totalRetries());

        $this->service->resetRun();
        $this->assertSame(0, $this->service->totalRetries());
        $this->assertTrue($this->service->canRetryIds());
        $this->assertTrue($this->service->canRetryCcr());
    }
}
