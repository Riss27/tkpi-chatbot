<?php

namespace Tests\Feature;

use App\Models\TkpiFood;
use App\Services\RagService;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifikasi SQL-Based RAG: jumlah kandidat, batas energi per kelas TDEE,
 * dan penyusunan konteks untuk prompt Gemini.
 */
class RagServiceTest extends TestCase
{
    use RefreshDatabase;

    private RagService $service;

    protected function setUp(): void
    {
        parent::setUp();
        // Kandidat diambil dari 200 data TKPI yang sebenarnya, bukan data palsu.
        $this->seed(TkpiFoodSeeder::class);
        $this->service = new RagService();
    }

    public function test_jumlah_kandidat_selalu_dalam_rentang_50_sampai_80(): void
    {
        foreach ([1200.0, 1500.0, 1999.99, 2000.0, 2500.0, 3000.0, 3000.01, 4000.0] as $tdee) {
            $count = $this->service->retrieve($tdee)->count();

            $this->assertGreaterThanOrEqual(50, $count, "TDEE {$tdee} menghasilkan {$count} kandidat");
            $this->assertLessThanOrEqual(80, $count, "TDEE {$tdee} menghasilkan {$count} kandidat");
        }
    }

    public function test_batas_energi_ditentukan_nilai_tdee_di_titik_batas(): void
    {
        // Bab 4.4.1 tidak menyebut inklusif/eksklusif; yang dipakai:
        // low < 2000, mid 2000-3000, high > 3000.
        $this->assertSame(200, $this->service->energyCap(1999.99));
        $this->assertSame(350, $this->service->energyCap(2000.0));
        $this->assertSame(350, $this->service->energyCap(3000.0));
        $this->assertNull($this->service->energyCap(3000.01));

        // Nilai jauh di dalam kelas juga harus konsisten.
        $this->assertSame(200, $this->service->energyCap(1200.0));
        $this->assertNull($this->service->energyCap(4500.0));
    }

    public function test_karbohidrat_patuh_batas_energi_pada_kelas_tdee_rendah(): void
    {
        $foods = $this->service->retrieve(1800.0)
            ->whereIn('food_group', ['Serealia', 'Umbi']);

        // Kuota karbo 14 terpenuhi dari pool <=200 kkal, jadi seluruh item
        // karbo pada hasil akhir harus patuh batas.
        $this->assertSame(14, $foods->count());
        $this->assertTrue($foods->every(fn (TkpiFood $f) => (float) $f->energy_kcal <= 200));
    }

    public function test_kelompok_lain_tidak_dibatasi_energi(): void
    {
        // Lemak dan Minyak punya item ~880 kkal. Pada TDEE rendah pun kelompok
        // ini tidak boleh tersaring, kalau tidak pilihan menu kehilangan minyak.
        $foods = $this->service->retrieve(1500.0);

        $this->assertTrue(
            $foods->contains(fn (TkpiFood $f) => (float) $f->energy_kcal > 350),
            'Kandidat TDEE rendah masih harus memuat pangan padat energi dari kelompok non-karbo.',
        );
    }

    public function test_pangan_tanpa_energi_tidak_pernah_menjadi_kandidat(): void
    {
        // QR0226 Air dalam kemasan = 0 kkal.
        $ids = $this->service->retrieve(2500.0)->pluck('id');

        $this->assertFalse(
            $ids->contains(TkpiFood::where('tkpi_code', 'QR0226')->value('id')),
        );
    }

    public function test_konteks_memuat_id_nama_dan_energi_per_100_gram(): void
    {
        $food = TkpiFood::where('tkpi_code', 'AP0001')->first();
        $context = $this->service->buildContext(collect([$food]));

        $this->assertSame("[ID:{$food->id}] Nasi (Serealia) = 180.00 kkal/100g", $context);
    }
}
