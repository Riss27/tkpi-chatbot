<?php

namespace App\Services;

use App\Models\TkpiFood;
use Illuminate\Support\Collection;

/**
 * Pengambilan kandidat pangan dari tabel tkpi_foods (SQL-Based RAG).
 *
 * Peran layanan ini adalah menyusutkan 200 baris TKPI menjadi 50-80 kandidat
 * yang relevan dengan kelas energi pengguna, lalu merangkainya menjadi teks
 * konteks yang dikirim ke Gemini. Semua angka energi tetap berasal dari
 * database, bukan dari model bahasa.
 */
class RagService
{
    /**
     * Batas minimum kandidat (SR-07). Bila kuota per komponen tidak terpenuhi,
     * pool dilengkapi dari sisa data agar batas ini tetap tercapai.
     */
    public const MIN_CANDIDATES = 50;

    /**
     * Komponen yang mendapat batas energi per 100 gram. Bab 4.4.1 hanya
     * mencontohkan penyaringan pada Serealia dan Umbi; kelompok lain seperti
     * Lemak dan Minyak sengaja dibiarkan agar tidak tersaring habis.
     */
    private const CAPPED_COMPONENT = 'carb';

    /**
     * Ambil kandidat pangan untuk target energi tertentu.
     *
     * @return Collection<int, TkpiFood>
     */
    public function retrieve(float $tdeeKcal): Collection
    {
        $quotas = config('rag.quotas');
        $groups = config('rag.groups');
        $cap = $this->energyCap($tdeeKcal);

        $selected = collect();

        foreach ($quotas as $component => $quota) {
            $componentGroups = $groups[$component];
            $isCapped = $component === self::CAPPED_COMPONENT && $cap !== null;

            $foods = $this->query($componentGroups, $isCapped ? $cap : null, $quota);

            // Fallback: bila batas energi membuat komponen ini kurang dari
            // kuota, ulangi tanpa batas. Kuota Tabel 4.15 lebih penting
            // daripada preferensi densitas energi.
            if ($isCapped && $foods->count() < $quota) {
                $foods = $this->query($componentGroups, null, $quota);
            }

            $selected = $selected->merge($foods);
        }

        // Satu pangan tidak boleh muncul dua kali walau kelompoknya terdaftar
        // di lebih dari satu komponen.
        $selected = $selected->unique('id')->values();

        // Bila total masih di bawah 50 (misal karena data satu kelompok tipis),
        // lengkapi acak dari sisa pool yang belum terpilih.
        if ($selected->count() < self::MIN_CANDIDATES) {
            $needed = self::MIN_CANDIDATES - $selected->count();
            $filler = TkpiFood::query()
                ->where('energy_kcal', '>', 0)
                ->whereNotIn('id', $selected->pluck('id'))
                ->inRandomOrder()
                ->limit($needed)
                ->get();

            $selected = $selected->merge($filler)->values();
        }

        // Diacak agar urutan tidak bias kelompok: Gemini cenderung memilih
        // item di awal daftar.
        return $selected->shuffle()->values();
    }

    /**
     * Batas energi per 100 gram untuk kelas TDEE tertentu, atau null bila
     * tidak dibatasi.
     *
     * Bab 4.4.1 tidak menyebut batas inklusif/eksklusif. Yang dipakai:
     * low < 2000, mid 2000 <= TDEE <= 3000, high > 3000.
     */
    public function energyCap(float $tdeeKcal): ?int
    {
        return match (true) {
            $tdeeKcal < 2000 => config('rag.energy_cap.low'),
            $tdeeKcal <= 3000 => config('rag.energy_cap.mid'),
            default => config('rag.energy_cap.high'),
        };
    }

    /**
     * Rangkai kandidat menjadi konteks teks untuk prompt Gemini.
     * Format sengaja memuat ID numerik karena itulah nilai yang harus
     * dikembalikan model pada field tkpi_food_id.
     *
     * @param  Collection<int, TkpiFood>  $foods
     */
    public function buildContext(Collection $foods): string
    {
        return $foods
            ->map(fn (TkpiFood $food) => sprintf(
                '[ID:%d] %s (%s) = %s kkal/100g',
                $food->id,
                $food->food_name,
                $food->food_group,
                number_format((float) $food->energy_kcal, 2, '.', ''),
            ))
            ->implode("\n");
    }

    /**
     * @param  array<int, string>  $groups
     * @return Collection<int, TkpiFood>
     */
    private function query(array $groups, ?int $maxKcal, int $limit): Collection
    {
        return TkpiFood::query()
            ->whereIn('food_group', $groups)
            // Air kemasan 0 kkal tidak berguna sebagai bahan menu.
            ->where('energy_kcal', '>', 0)
            ->when($maxKcal !== null, fn ($q) => $q->where('energy_kcal', '<=', $maxKcal))
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }
}
