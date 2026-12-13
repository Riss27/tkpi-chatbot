<?php

namespace App\Services;

use App\Models\TkpiFood;
use Illuminate\Support\Collection;

/**
 * Pencocokan nama pangan keluaran Gemini dengan entri tkpi_foods.
 *
 * Dipakai pada Kondisi 1 dan 2 pengujian Bab 5, yang tidak memuat
 * tkpi_food_id. Tahapannya mengikuti Subbab 3.2.3:
 *
 *   1. pencocokan persis
 *   2. penyeragaman nama (kata penghubung dibuang, sinonim dari
 *      config/pencocokan.php, kata olahan DIPERTAHANKAN)
 *   3. kemiripan nama dengan cakupan token
 *   4. kandidat berskor sama -> verifikasi manual
 *
 * Beberapa butir pada Tabel B-2 tidak dapat diproduksi ulang secara
 * deterministik; perbedaannya dicatat di docs/uji-matcher-bab3.md.
 * Daftar kata dan sinonim TIDAK boleh diubah setelah hasil P01-P20 dilihat.
 */
class FoodNameMatcher
{
    /** Menampung 200 baris TKPI agar tidak dikueri ulang per butir. */
    private ?Collection $foods = null;

    /**
     * @return array{
     *     status: string,
     *     score: float,
     *     tkpi_food_id: int|null,
     *     tkpi_code: string|null,
     *     food_name: string|null,
     *     kandidat_seri: array<int, array<string, mixed>>,
     *     catatan: string|null
     * }
     */
    public function match(string $name): array
    {
        $query = $this->queryTokens($name);

        if ($query === []) {
            return $this->notFound('Nama pangan kosong setelah penyeragaman.');
        }

        $queryText = implode(' ', $query);

        $scored = $this->foods()
            ->map(fn (TkpiFood $food) => [
                'food' => $food,
                'score' => round($this->coverage($query, $this->tkpiTokens($food)), 4),
            ])
            ->sortByDesc('score')
            ->values();

        $best = (float) $scored->first()['score'];
        $kemungkinan = (float) config('pencocokan.ambang.kemungkinan');

        if ($best < $kemungkinan) {
            return $this->notFound(sprintf(
                'Cakupan token tertinggi %.4f di bawah ambang %.2f.',
                $best,
                $kemungkinan,
            ));
        }

        $contenders = $scored
            ->filter(fn (array $row) => $row['score'] >= $best - (float) config('pencocokan.toleransi_seri'))
            ->values();

        if ($contenders->count() > 1) {
            $chosen = $this->resolveTie($contenders, $best);

            if ($chosen !== null) {
                return $chosen;
            }

            return $this->ambiguous(
                $contenders->map(fn (array $row) => $this->rowFor($row['food'], (float) $row['score']))->all(),
                'Beberapa entri TKPI memiliki cakupan token yang sama kuat.',
            );
        }

        $top = $scored->first();

        return $this->statusFor($top['food'], (float) $top['score']);
    }

    /**
     * Beberapa entri sama kuat (mis. Wortel segar/rebus/kukus). Bila skor
     * tertinggi penuh, bentuk segar/mentah dipilih lebih dulu; bila tetap
     * tidak tunggal, kembalikan null agar diputuskan sebagai verifikasi manual.
     *
     * @param  Collection<int, array{food: TkpiFood, score: float}>  $contenders
     * @return array<string, mixed>|null
     */
    private function resolveTie(Collection $contenders, float $best): ?array
    {
        if ($best < 1.0) {
            return null;
        }

        foreach ((array) config('pencocokan.preferensi_olahan') as $preference) {
            $preferred = $contenders->filter(
                fn (array $row) => str_contains(mb_strtolower($row['food']->food_name), $preference),
            );

            if ($preferred->count() === 1) {
                $row = $preferred->first();

                return $this->rowFor($row['food'], (float) $row['score'], 'cocok');
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function statusFor(TkpiFood $food, float $score): array
    {
        $cocok = (float) config('pencocokan.ambang.cocok');
        $kemungkinan = (float) config('pencocokan.ambang.kemungkinan');

        if ($score >= $cocok) {
            return $this->rowFor($food, $score, 'cocok');
        }

        if ($score >= $kemungkinan) {
            return $this->rowFor($food, $score, 'kemungkinan');
        }

        return $this->notFound(
            sprintf('Cakupan token tertinggi %.4f di bawah ambang %.2f.', $score, $kemungkinan),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rowFor(TkpiFood $food, float $score, string $status = 'kandidat'): array
    {
        return [
            'status' => $status,
            'score' => $score,
            'tkpi_food_id' => (int) $food->id,
            'tkpi_code' => $food->tkpi_code,
            'food_name' => $food->food_name,
            'kandidat_seri' => [],
            'catatan' => null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     * @return array<string, mixed>
     */
    private function ambiguous(array $candidates, string $reason): array
    {
        $scores = array_column($candidates, 'score');

        return [
            'status' => 'verifikasi manual',
            'score' => round((float) ($scores[0] ?? 0), 4),
            'tkpi_food_id' => null,
            'tkpi_code' => null,
            'food_name' => null,
            'kandidat_seri' => $candidates,
            'catatan' => $reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notFound(?string $note = null): array
    {
        return [
            'status' => 'tidak ditemukan',
            'score' => 0.0,
            'tkpi_food_id' => null,
            'tkpi_code' => null,
            'food_name' => null,
            'kandidat_seri' => [],
            'catatan' => $note,
        ];
    }

    /**
     * Penyeragaman nama keluaran model: huruf kecil, tanda baca dibuang,
     * catatan pemakaian setelah "untuk" dipotong, kata penghubung dibuang,
     * lalu sinonim.
     *
     * @return array<int, string>
     */
    public function queryTokens(string $name): array
    {
        return $this->applySynonyms($this->baseTokens($name));
    }

    /**
     * Penyeragaman nama entri TKPI. Sinonim TIDAK diterapkan karena sinonim
     * memetakan kosakata model ke kosakata TKPI; menerapkannya dua arah
     * membuat "Pisang ambon, segar" menjadi "pisang ambon ambon".
     *
     * @return array<int, string>
     */
    private function tkpiTokens(TkpiFood $food): array
    {
        return $this->baseTokens($food->food_name);
    }

    /**
     * @return array<int, string>
     */
    private function baseTokens(string $name): array
    {
        $name = mb_strtolower($name);

        $name = preg_replace('/[^a-z0-9\s]/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        $name = trim($name);

        // "minyak zaitun untuk olesan" -> "minyak zaitun"
        $name = preg_split('/\s+untuk\s+/u', $name)[0] ?? $name;

        $penghubung = array_map('mb_strtolower', (array) config('pencocokan.kata_penghubung'));

        return array_values(array_filter(
            explode(' ', $name),
            fn (string $token) => $token !== '' && ! in_array($token, $penghubung, true),
        ));
    }

    /**
     * Ganti frasa sinonim terpanjang lebih dulu, pada tingkat token.
     *
     * Penggantian dilakukan per token agar sinonim tidak pernah menempel dua
     * kali: "pisang ambon" tidak boleh menjadi "pisang ambon ambon".
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function applySynonyms(array $tokens): array
    {
        $synonyms = (array) config('pencocokan.sinonim');
        $keys = array_keys($synonyms);
        usort($keys, fn (string $a, string $b) => substr_count($b, ' ') <=> substr_count($a, ' '));

        foreach ($keys as $key) {
            $needle = explode(' ', $key);
            $replace = explode(' ', $synonyms[$key]);
            $result = [];
            $i = 0;
            $total = count($tokens);
            $panjang = count($needle);

            while ($i < $total) {
                if (array_slice($tokens, $i, $panjang) === $needle) {
                    // Jangan menempel dua kali: "pisang ambon" tidak boleh
                    // menjadi "pisang ambon ambon".
                    if (count($replace) >= $panjang && array_slice($tokens, $i, count($replace)) === $replace) {
                        foreach ($replace as $token) {
                            $result[] = $token;
                        }
                        $i += count($replace);

                        continue;
                    }

                    foreach ($replace as $token) {
                        $result[] = $token;
                    }
                    $i += $panjang;

                    continue;
                }

                $result[] = $tokens[$i];
                $i++;
            }

            $tokens = $result;
        }

        return $tokens;
    }

    /**
     * Bagian token kueri yang muncul pada nama kandidat.
     *
     * @param  array<int, string>  $query
     * @param  array<int, string>  $candidate
     */
    private function coverage(array $query, array $candidate): float
    {
        $query = array_values(array_unique($query));

        if ($query === []) {
            return 0.0;
        }

        $hit = count(array_intersect($query, array_values(array_unique($candidate))));

        return $hit / count($query);
    }

    /**
     * 200 baris TKPI, dimuat sekali per proses.
     *
     * @return Collection<int, TkpiFood>
     */
    private function foods(): Collection
    {
        return $this->foods ??= TkpiFood::query()->get(['id', 'tkpi_code', 'food_name', 'energy_kcal']);
    }
}
