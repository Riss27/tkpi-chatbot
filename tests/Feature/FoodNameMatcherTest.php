<?php

namespace Tests\Feature;

use App\Models\TkpiFood;
use App\Services\FoodNameMatcher;
use Database\Seeders\TkpiFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian pencocokan nama pangan (Subbab 3.2.3) yang dipakai pada
 * Kondisi 1 dan 2 pengujian Bab 5.
 *
 * Aturan pencocokan dibekukan bersama tag freeze-uji-p2. Tes ini mengunci
 * perilaku yang sudah dilaporkan di docs/uji-matcher-bab3.md.
 */
class FoodNameMatcherTest extends TestCase
{
    use RefreshDatabase;

    private FoodNameMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TkpiFoodSeeder::class);
        $this->matcher = new FoodNameMatcher();
    }

    public function test_nama_identik_setelah_penyeragaman_dinyatakan_cocok(): void
    {
        $hasil = $this->matcher->match('Nasi merah');

        $this->assertSame('cocok', $hasil['status']);
        $this->assertSame('Nasi beras merah', $hasil['food_name']);
        $this->assertSame(1.0, $hasil['score']);
    }

    public function test_sinonim_diterapkan_sekali_saja(): void
    {
        $hasil = $this->matcher->match('Pisang');

        $this->assertSame('cocok', $hasil['status']);
        $this->assertSame('Pisang ambon, segar', $hasil['food_name']);
        $this->assertSame(1.0, $hasil['score']);
    }

    public function test_kata_olahan_dipertahankan_saat_mencocokkan(): void
    {
        $hasil = $this->matcher->match('Telur ayam rebus');

        // Dua entri rebus sama kuat (ras dan kampung), jadi verifikasi manual.
        // Yang penting: entri "Telur ayam, dadar, masakan" (251 kkal) tidak
        // boleh terpilih hanya karena kata "rebus" dibuang.
        $this->assertSame('verifikasi manual', $hasil['status']);
        $this->assertEmpty(
            array_filter($hasil['kandidat_seri'], fn (array $row) => $row['food_name'] === 'Telur ayam, dadar, masakan'),
        );
    }

    public function test_beberapa_kandidat_sama_kuat_menghasilkan_verifikasi_manual(): void
    {
        $hasil = $this->matcher->match('Dada ayam');

        $this->assertSame('verifikasi manual', $hasil['status']);
        $this->assertCount(3, $hasil['kandidat_seri']);
        $this->assertNull($hasil['tkpi_food_id']);
    }

    public function test_preferensi_bentuk_segar_dipakai_saat_skor_penuh(): void
    {
        $hasil = $this->matcher->match('Kentang');

        $this->assertSame('cocok', $hasil['status']);
        $this->assertSame('Kentang, segar', $hasil['food_name']);
    }

    public function test_pangan_komposit_tanpa_entri_tunggal_tidak_ditemukan(): void
    {
        $hasil = $this->matcher->match('Brokoli dan wortel');

        $this->assertSame('tidak ditemukan', $hasil['status']);
        $this->assertNull($hasil['tkpi_food_id']);
    }

    public function test_kata_tidak_dikenal_di_bawah_ambang_kemungkinan(): void
    {
        $hasil = $this->matcher->match('Minyak wijen');

        $this->assertSame('tidak ditemukan', $hasil['status']);
        $this->assertSame(0.0, $hasil['score']);
    }

    public function test_tabel_b2_menghasilkan_keberadaan_pangan_74_persen(): void
    {
        $rows = require database_path('data/uji-pendahuluan-bab3.php');

        $cocok = 0;
        foreach ($rows as $row) {
            if ($this->matcher->match($row['nama'])['status'] === 'cocok') {
                $cocok++;
            }
        }

        $this->assertCount(58, $rows);
        $this->assertSame(43, $cocok, 'Perubahan aturan pencocokan menggeser angka yang dilaporkan di Bab 3/5.');
    }
}
