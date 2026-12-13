<?php

namespace App\Services;

use App\Models\TkpiFood;
use Illuminate\Support\Collection;

/**
 * Validasi deterministik keluaran Gemini (Tabel 4.20 Bab 4).
 *
 * Layanan ini tidak memanggil API dan tidak menyimpan apa pun. Tugasnya
 * memeriksa struktur, keabsahan ID pangan, menghitung ulang energi dari
 * tabel tkpi_foods, lalu menghitung CCR. Semua angka yang dipakai UI berasal
 * dari sini, bukan dari `estimated_energy_kcal` model.
 */
class MenuValidationService
{
    public const MEAL_TIMES = ['pagi', 'siang', 'malam'];

    /** Auto-retry ID tidak valid maksimal 2 kali. */
    public const MAX_ID_RETRIES = 2;

    /** Auto-retry CCR di bawah ambang maksimal 1 kali. */
    public const MAX_CCR_RETRIES = 1;

    /** Ambang patuh: toleransi +-10% dari TDEE. */
    public const COMPLIANCE_THRESHOLD = 90.0;

    /** Minimal bahan per waktu makan sesuai Tabel 4.18. */
    public const MIN_ITEMS_PER_MEAL = 2;

    /**
     * CCR percobaan pertama yang strukturnya valid pada satu eksekusi.
     *
     * Dipakai sebagai kolom `ccr_awal` pada ekspor Fase 4: nilai sebelum
     * auto-retry gramasi. Untuk eksekusi yang lolos pada percobaan pertama,
     * nilainya sama dengan CCR akhir.
     */
    private ?float $initialCcrPercent = null;

    /** Jumlah retry ID dan retry CCR pada eksekusi berjalan. */
    private int $idRetryCount = 0;

    private int $ccrRetryCount = 0;

    /**
     * Mulai eksekusi baru. Wajib dipanggil sekali per permintaan/eksekusi agar
     * CCR percobaan pertama tidak terbawa dari eksekusi sebelumnya (mis. pada
     * command pengujian yang memproses banyak profil dalam satu proses).
     */
    public function resetRun(): void
    {
        $this->initialCcrPercent = null;
        $this->idRetryCount = 0;
        $this->ccrRetryCount = 0;
    }

    /** CCR percobaan pertama pada eksekusi berjalan; null bila belum ada. */
    public function initialCcrPercent(): ?float
    {
        return $this->initialCcrPercent;
    }

    /**
     * Penghitung retry disimpan di layanan, bukan di kolom basis data, agar
     * pemecahan retry ID dan retry CCR dapat dilaporkan per eksekusi tanpa
     * menambah skema Tabel 4.13.
     */
    public function idRetryCount(): int
    {
        return $this->idRetryCount;
    }

    public function ccrRetryCount(): int
    {
        return $this->ccrRetryCount;
    }

    public function totalRetries(): int
    {
        return $this->idRetryCount + $this->ccrRetryCount;
    }

    /** Masih boleh retry karena ID tidak valid? */
    public function canRetryIds(): bool
    {
        return $this->idRetryCount < self::MAX_ID_RETRIES;
    }

    /** Masih boleh retry karena CCR di bawah ambang? */
    public function canRetryCcr(): bool
    {
        return $this->ccrRetryCount < self::MAX_CCR_RETRIES;
    }

    public function recordIdRetry(): void
    {
        $this->idRetryCount++;
    }

    public function recordCcrRetry(): void
    {
        $this->ccrRetryCount++;
    }

    /**
     * Tahap 1: kelengkapan struktur dan keabsahan ID.
     *
     * Kondisi dinyatakan valid bila ketiga waktu makan ada, setiap waktu makan
     * berisi minimal dua bahan, semua `portion_gram` > 0, dan setiap
     * `tkpi_food_id` ada di tkpi_foods sekaligus berasal dari kandidat yang
     * dikirim pada sesi berjalan.
     *
     * @param  array<int, array<string, mixed>>  $meals
     * @param  array<int, int>  $allowedIds
     * @return array{valid: bool, missing_meal_times: array<int, string>, invalid_portions: array<int, array<string, mixed>>, unknown_ids: array<int, int>, outside_candidate_ids: array<int, int>, short_meals: array<int, string>, total_ids: int}
     */
    public function validateStructureAndIds(array $meals, array $allowedIds): array
    {
        $seenTimes = [];
        $invalidPortions = [];
        $shortMeals = [];
        $ids = [];

        foreach ($meals as $meal) {
            $time = $meal['meal_time'] ?? null;
            $items = $meal['items'] ?? [];
            $seenTimes[] = $time;

            if (in_array($time, self::MEAL_TIMES, true) && count($items) < self::MIN_ITEMS_PER_MEAL) {
                $shortMeals[] = $time;
            }

            foreach ($items as $item) {
                $ids[] = (int) ($item['tkpi_food_id'] ?? 0);

                if (! is_numeric($item['portion_gram'] ?? null) || (float) $item['portion_gram'] <= 0) {
                    $invalidPortions[] = [
                        'meal_time' => $time,
                        'tkpi_food_id' => (int) ($item['tkpi_food_id'] ?? 0),
                        'portion_gram' => $item['portion_gram'] ?? null,
                    ];
                }
            }
        }

        $missingTimes = array_values(array_diff(self::MEAL_TIMES, array_filter($seenTimes, 'is_string')));
        $uniqueIds = array_values(array_unique($ids));

        // Dua kegagalan dibedakan agar pesan koreksi tepat: ID yang tidak ada
        // di database berbeda penanganannya dengan ID yang ada tetapi tidak
        // pernah ditawarkan sebagai kandidat.
        $knownIds = TkpiFood::whereIn('id', $uniqueIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $unknownIds = array_values(array_diff($uniqueIds, $knownIds));
        $outsideIds = array_values(array_diff($knownIds, array_map('intval', $allowedIds)));

        $valid = $missingTimes === []
            && $invalidPortions === []
            && $unknownIds === []
            && $outsideIds === []
            && $shortMeals === [];

        return [
            'valid' => $valid,
            'missing_meal_times' => $missingTimes,
            'invalid_portions' => $invalidPortions,
            'unknown_ids' => $unknownIds,
            'outside_candidate_ids' => $outsideIds,
            'short_meals' => $shortMeals,
            'total_ids' => count($ids),
        ];
    }

    /**
     * Tahap 2: hitung ulang energi dari data TKPI.
     *
     * `estimated_energy_kcal` diabaikan sebagai angka tampilan; nilainya hanya
     * disalin ke `llm_claimed_energy_kcal` untuk audit deviasi. Porsi dianggap
     * berat bersih (BDD 100%), jadi bdd_percent tidak dipakai.
     *
     * @param  array<int, array<string, mixed>>  $meals
     * @param  Collection<int, TkpiFood>  $foods  Kandidat, sudah di-keyById.
     * @return array{items: array<int, array<string, mixed>>, total_kcal: float}
     */
    public function recalculate(array $meals, Collection $foods): array
    {
        $items = [];
        $total = 0.0;

        foreach ($meals as $meal) {
            foreach ($meal['items'] as $item) {
                $food = $foods->get((int) $item['tkpi_food_id']);
                $portion = (float) $item['portion_gram'];
                $calculated = round(($portion / 100) * (float) $food->energy_kcal, 2);

                $items[] = [
                    'tkpi_food_id' => $food->id,
                    'meal_time' => $meal['meal_time'],
                    'portion_gram' => $portion,
                    'llm_claimed_energy_kcal' => (float) $item['estimated_energy_kcal'],
                    'calculated_energy_kcal' => $calculated,
                ];

                $total += $calculated;
            }
        }

        return ['items' => $items, 'total_kcal' => round($total, 2)];
    }

    /**
     * Tahap 3: selisih energi dan Caloric Compliance Rate.
     *
     * Nilai CCR pertama yang dihitung pada eksekusi berjalan disimpan sebagai
     * CCR awal (sebelum retry gramasi). Pemanggilan berikutnya, yaitu hasil
     * retry, tidak menimpanya.
     *
     * @return array{energy_diff_kcal: float, ccr_percent: float, is_compliant: bool}
     */
    public function computeCcr(float $totalKcal, float $tdeeKcal): array
    {
        if ($tdeeKcal <= 0) {
            return ['energy_diff_kcal' => 0.0, 'ccr_percent' => 0.0, 'is_compliant' => false];
        }

        $diff = round($totalKcal - $tdeeKcal, 2);
        $ccr = round((1 - abs($tdeeKcal - $totalKcal) / $tdeeKcal) * 100, 2);

        $this->initialCcrPercent ??= $ccr;

        return [
            'energy_diff_kcal' => $diff,
            'ccr_percent' => $ccr,
            'is_compliant' => $ccr >= self::COMPLIANCE_THRESHOLD,
        ];
    }

    /**
     * Umpan balik korektif untuk ID tidak valid (Bab 4.5.3 tahap 1).
     *
     * @param  array<string, mixed>  $errors  Hasil validateStructureAndIds().
     */
    public function buildIdFeedback(array $errors): string
    {
        $lines = ['Keluaran sebelumnya tidak lolos validasi sistem.'];

        if ($errors['unknown_ids'] !== []) {
            $lines[] = 'ID pangan berikut tidak ada pada basis data TKPI: '
                .implode(', ', $errors['unknown_ids']).'.';
        }

        if ($errors['outside_candidate_ids'] !== []) {
            $lines[] = 'ID pangan berikut ada di TKPI tetapi tidak termasuk kandidat sesi ini: '
                .implode(', ', $errors['outside_candidate_ids']).'.';
        }

        if ($errors['missing_meal_times'] !== []) {
            $lines[] = 'Waktu makan yang belum lengkap: '.implode(', ', $errors['missing_meal_times']).'.';
        }

        if ($errors['short_meals'] !== []) {
            $lines[] = 'Waktu makan dengan kurang dari dua bahan: '.implode(', ', $errors['short_meals']).'.';
        }

        if ($errors['invalid_portions'] !== []) {
            $lines[] = 'Porsi gram tidak valid (> 0) pada ID: '
                .implode(', ', array_column($errors['invalid_portions'], 'tkpi_food_id')).'.';
        }

        $lines[] = 'Susun ulang memakai hanya ID dari daftar kandidat yang diberikan, '
            .'tiga waktu makan (pagi, siang, malam), minimal dua bahan per waktu makan, dan porsi gram lebih dari nol.';

        return implode("\n", $lines);
    }

    /**
     * Umpan balik kuantitatif untuk CCR di bawah ambang (Bab 4.5.3 tahap 3).
     */
    public function buildCcrFeedback(float $totalKcal, float $tdeeKcal, float $ccrPercent): string
    {
        $diff = round($totalKcal - $tdeeKcal, 2);

        return sprintf(
            "Total energi menu sebelumnya %.2f kkal, sedangkan target TDEE %.2f kkal (selisih %+.2f kkal, CCR %.2f%%).\n"
            ."CCR minimal yang diterima adalah %.0f%%. Sesuaikan gramasi bahan agar total energi berada dalam toleransi +-10%% dari target.",
            $totalKcal,
            $tdeeKcal,
            $diff,
            $ccrPercent,
            self::COMPLIANCE_THRESHOLD,
        );
    }
}
