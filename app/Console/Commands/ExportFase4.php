<?php

namespace App\Console\Commands;

use App\Exceptions\GeminiException;
use App\Models\TkpiFood;
use App\Services\FoodNameMatcher;
use App\Services\GeminiService;
use App\Services\MenuValidationService;
use App\Services\RagService;
use App\Services\TdeeService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ExportFase4 extends Command
{
    protected $signature = 'fase4:export
        {--profil= : Kode profil tertentu, misal P06}
        {--kondisi= : Kondisi tertentu (1, 2, atau 3)}
        {--pilot : Jalankan pilot 9 run (P06, P13, P17 x kondisi 1, 2, 3) ke folder hasil-pilot}';

    protected $description = 'Ekspor hasil pengujian Fase 4 (pilot atau 20 profil x 3 kondisi) ke CSV/JSON';

    private const JEDA_DETIK = 4;

    private const PILOT_PROFILES = ['P06', 'P13', 'P17'];

    private MenuValidationService $validationService;

    private GeminiService $geminiService;

    private TdeeService $tdeeService;

    private RagService $ragService;

    private ?FoodNameMatcher $foodNameMatcher = null;

    public function handle(): int
    {
        $this->validationService = app(MenuValidationService::class);
        $this->geminiService = app(GeminiService::class);
        $this->tdeeService = app(TdeeService::class);
        $this->ragService = app(RagService::class);
        if (class_exists(FoodNameMatcher::class)) {
            $this->foodNameMatcher = app(FoodNameMatcher::class);
        }

        $profilCsv = base_path('database/data/profil-uji-p01-p20.csv');
        if (! is_file($profilCsv)) {
            $this->error("Berkas profil tidak ditemukan: {$profilCsv}");

            return self::FAILURE;
        }

        $profiles = $this->loadProfiles($profilCsv);
        if ($profiles === []) {
            $this->error('Dataset profil kosong.');

            return self::FAILURE;
        }

        $isPilot = (bool) $this->option('pilot');
        $selectedProfil = $this->option('profil') ? strtoupper((string) $this->option('profil')) : null;
        $selectedKondisi = $this->option('kondisi') !== null ? (int) $this->option('kondisi') : null;

        if ($selectedKondisi !== null && ! in_array($selectedKondisi, [1, 2, 3], true)) {
            $this->error('Opsi --kondisi harus 1, 2, atau 3.');

            return self::FAILURE;
        }

        $targetProfiles = $this->resolveTargetProfiles($profiles, $isPilot, $selectedProfil);
        if ($targetProfiles === []) {
            $this->error('Profil target tidak ditemukan.');

            return self::FAILURE;
        }

        $targetConditions = $selectedKondisi !== null ? [$selectedKondisi] : [1, 2, 3];

        $baseDir = storage_path('app/fase4');
        $outDir = $isPilot ? "{$baseDir}/hasil-pilot" : "{$baseDir}/hasil-final";
        $responsesDir = "{$outDir}/responses";

        if (! is_dir($responsesDir)) {
            mkdir($responsesDir, 0775, true);
        }

        /** @var Collection<int, TkpiFood> $allFoods */
        $allFoods = TkpiFood::query()->get()->keyBy('id');

        $runsRows = [];
        $itemsRows = [];
        $runsDetail = [];

        $totalRuns = count($targetProfiles) * count($targetConditions);
        $index = 0;

        foreach ($targetConditions as $kondisi) {
            foreach ($targetProfiles as $profil) {
                $index++;
                $profileId = $profil['profile_id'];
                $runId = sprintf('C%d-%s', $kondisi, $profileId);
                $responseFile = "{$responsesDir}/{$runId}.json";

                $tdeeCalc = $this->tdeeService->calculate(
                    $profil['age'],
                    $profil['gender'],
                    $profil['weight_kg'],
                    $profil['height_cm'],
                    $profil['activity_level'],
                );

                // Mode resumable: jika respons mentah sudah ada, baca ulang tanpa memanggil API.
                if (is_file($responseFile)) {
                    $this->line("[{$index}/{$totalRuns}] Lewati panggilan API (resumable): {$runId}");
                    $rawBody = (string) file_get_contents($responseFile);
                    $entry = $this->evaluateFromRawBody($runId, $kondisi, $profil, $tdeeCalc, $rawBody, $allFoods, null, 0);
                } else {
                    $this->info("[{$index}/{$totalRuns}] Menjalankan {$runId}...");
                    $entry = $this->executeLiveRun($runId, $kondisi, $profil, $tdeeCalc, $allFoods, $responseFile);

                    if ($index < $totalRuns) {
                        sleep(self::JEDA_DETIK);
                    }
                }

                $runsRows[] = $entry['run_row'];
                foreach ($entry['item_rows'] as $itemRow) {
                    $itemsRows[] = $itemRow;
                }
                $runsDetail[] = $entry['detail'];
            }
        }

        $this->writeCsv("{$outDir}/runs.csv", $runsRows);
        $this->writeCsv("{$outDir}/items.csv", $itemsRows);
        file_put_contents("{$outDir}/runs.json", json_encode($runsDetail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $ringkasan = $this->buildSummary($runsRows, $itemsRows, $isPilot);
        file_put_contents("{$outDir}/ringkasan.json", json_encode($ringkasan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->info("Selesai. Hasil disimpan di: {$outDir}");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profiles
     * @return array<int, array<string, mixed>>
     */
    private function resolveTargetProfiles(array $profiles, bool $isPilot, ?string $selectedProfil): array
    {
        if ($selectedProfil !== null) {
            return isset($profiles[$selectedProfil]) ? [$profiles[$selectedProfil]] : [];
        }

        if ($isPilot) {
            $result = [];
            foreach (self::PILOT_PROFILES as $code) {
                if (isset($profiles[$code])) {
                    $result[] = $profiles[$code];
                }
            }

            return $result;
        }

        return array_values($profiles);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadProfiles(string $csvPath): array
    {
        $rows = array_map('str_getcsv', file($csvPath) ?: []);
        if ($rows === []) {
            return [];
        }

        $header = array_map('trim', (array) array_shift($rows));
        $map = [];

        foreach ($rows as $row) {
            if (! is_array($row) || count($row) < count($header)) {
                continue;
            }
            $assoc = array_combine($header, array_map('trim', $row));
            $codeRaw = $assoc['profil'] ?? $assoc['profile_id'] ?? '';
            if (! is_array($assoc) || $codeRaw === '') {
                continue;
            }

            $pid = strtoupper((string) $codeRaw);
            $rawGender = strtolower((string) ($assoc['jenis_kelamin'] ?? $assoc['gender'] ?? ''));
            $gender = in_array($rawGender, ['l', 'laki-laki', 'male', 'm'], true) ? 'male' : 'female';

            $rawActivity = strtolower((string) ($assoc['aktivitas'] ?? $assoc['activity_level'] ?? 'light'));
            $activity = match (true) {
                str_contains($rawActivity, 'berat') || $rawActivity === 'heavy' => 'heavy',
                str_contains($rawActivity, 'sedang') || $rawActivity === 'moderate' => 'moderate',
                default => 'light',
            };

            $map[$pid] = [
                'profile_id' => $pid,
                'gender' => $gender,
                'age' => (int) ($assoc['usia'] ?? $assoc['age'] ?? 25),
                'weight_kg' => (float) ($assoc['berat_kg'] ?? $assoc['weight_kg'] ?? 60),
                'height_cm' => (float) ($assoc['tinggi_cm'] ?? $assoc['height_cm'] ?? 165),
                'activity_level' => $activity,
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $profil
     * @param  array{pal_factor: float, bmr_kcal: float, tdee_kcal: float}  $tdeeCalc
     * @param  Collection<int, TkpiFood>  $allFoods
     * @return array{run_row: array<string, mixed>, item_rows: array<int, array<string, mixed>>, detail: array<string, mixed>}
     */
    private function executeLiveRun(
        string $runId,
        int $kondisi,
        array $profil,
        array $tdeeCalc,
        Collection $allFoods,
        string $responseFile,
    ): array {
        $this->validationService->resetRun();
        $startedAt = now()->toIso8601String();
        $startMicro = microtime(true);

        $tdeeKcal = (float) $tdeeCalc['tdee_kcal'];
        $apiRequests = 0;
        $httpStatus = null;
        $errorType = null;
        $parsed = null;
        $candidates = collect();

        if ($kondisi === 3) {
            $candidates = $this->ragService->retrieve($tdeeKcal);
        }

        try {
            $apiRequests++;
            if ($kondisi === 1 || $kondisi === 2) {
                $barisTdee = $kondisi === 2
                    ? strtr((string) config('prompt-uji.baris_tdee'), [':tdee' => number_format($tdeeKcal, 2, '.', '')])
                    : '';

                $text = strtr((string) config('prompt-uji.permintaan'), [
                    ':jenis_kelamin' => (string) config('prompt-uji.label_jenis_kelamin.'.$profil['gender']),
                    ':usia' => (string) $profil['age'],
                    ':berat' => number_format((float) $profil['weight_kg'], 2, '.', ''),
                    ':tinggi' => number_format((float) $profil['height_cm'], 2, '.', ''),
                    ':aktivitas' => (string) config('prompt-uji.label_aktivitas.'.$profil['activity_level']),
                    ':baris_tdee' => $barisTdee,
                ]);

                $payload = [
                    'systemInstruction' => [
                        'parts' => [['text' => (string) config('prompt-uji.system_instruksi')]],
                    ],
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $text]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'topP' => 0.95,
                        'seed' => 42,
                        'maxOutputTokens' => 8192,
                    ],
                ];

                $url = sprintf(
                    'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
                    config('services.gemini.model'),
                );

                $response = $this->geminiService->sendWithoutSchema($url, $payload);
                $httpStatus = $response->status();
                $rawBody = $response->body();
                file_put_contents($responseFile, $rawBody);

                $parsed = $this->geminiService->parseLooseJson($response->json('candidates.0.content.parts.0.text'));
            } else {
                $context = $this->ragService->buildContext($candidates);
                $parsed = $this->geminiService->recommendMenu([], 'Buatkan menu makan sehat untuk satu hari.', $tdeeKcal, $context, null);
                $rawBody = (string) ($this->geminiService->lastRawResponse() ?? '');
                file_put_contents($responseFile, $rawBody);
                $httpStatus = 200;
            }
        } catch (GeminiException $e) {
            $rawBody = (string) ($this->geminiService->lastRawResponse() ?? '');
            if ($rawBody !== '') {
                file_put_contents($responseFile, $rawBody);
            }
            $httpStatus = $e->httpStatus;
            $errorType = $e->errorType;
        }

        $durationMs = (int) round((microtime(true) - $startMicro) * 1000);
        $rawForEval = is_file($responseFile) ? (string) file_get_contents($responseFile) : '';

        return $this->buildRunOutput(
            $runId,
            $kondisi,
            $profil,
            $tdeeCalc,
            $startedAt,
            $durationMs,
            $apiRequests,
            $httpStatus,
            $errorType,
            $rawForEval,
            $parsed,
            $candidates,
            $allFoods,
        );
    }

    /**
     * @param  array<string, mixed>  $profil
     * @param  array{pal_factor: float, bmr_kcal: float, tdee_kcal: float}  $tdeeCalc
     * @param  Collection<int, TkpiFood>  $allFoods
     * @return array{run_row: array<string, mixed>, item_rows: array<int, array<string, mixed>>, detail: array<string, mixed>}
     */
    private function evaluateFromRawBody(
        string $runId,
        int $kondisi,
        array $profil,
        array $tdeeCalc,
        string $rawBody,
        Collection $allFoods,
        ?Collection $candidates,
        int $durationMs,
    ): array {
        $this->validationService->resetRun();
        $startedAt = now()->toIso8601String();
        $parsed = null;
        $errorType = null;
        $httpStatus = null;

        $decodedEnvelope = json_decode($rawBody, true);
        if (is_array($decodedEnvelope)) {
            $candidateText = $decodedEnvelope['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if (is_string($candidateText)) {
                $httpStatus = 200;
                if ($kondisi === 1 || $kondisi === 2) {
                    try {
                        $parsed = $this->geminiService->parseLooseJson($candidateText);
                    } catch (GeminiException $e) {
                        $errorType = $e->errorType;
                    }
                } else {
                    $inner = json_decode($candidateText, true);
                    if (is_array($inner) && isset($inner['meals']) && is_array($inner['meals'])) {
                        $parsed = $inner;
                    } else {
                        $errorType = 'json_invalid';
                    }
                }
            } elseif (isset($decodedEnvelope['error']['code'])) {
                $httpStatus = (int) $decodedEnvelope['error']['code'];
                $errorType = match (true) {
                    $httpStatus === 429 => 'http_429',
                    $httpStatus >= 500 => 'http_5xx',
                    $httpStatus >= 400 => 'http_4xx',
                    default => 'lain',
                };
            }
        }

        return $this->buildRunOutput(
            $runId,
            $kondisi,
            $profil,
            $tdeeCalc,
            $startedAt,
            $durationMs,
            1,
            $httpStatus,
            $errorType,
            $rawBody,
            $parsed,
            $candidates ?? collect(),
            $allFoods,
        );
    }

    /**
     * @param  array<string, mixed>  $profil
     * @param  array{pal_factor: float, bmr_kcal: float, tdee_kcal: float}  $tdeeCalc
     * @param  array<string, mixed>|null  $parsed
     * @param  Collection<int, TkpiFood>  $candidates
     * @param  Collection<int, TkpiFood>  $allFoods
     * @return array{run_row: array<string, mixed>, item_rows: array<int, array<string, mixed>>, detail: array<string, mixed>}
     */
    private function buildRunOutput(
        string $runId,
        int $kondisi,
        array $profil,
        array $tdeeCalc,
        string $startedAt,
        int $durationMs,
        int $apiRequests,
        ?int $httpStatus,
        ?string $errorType,
        string $rawBody,
        ?array $parsed,
        Collection $candidates,
        Collection $allFoods,
    ): array {
        $tdeeKcal = (float) $tdeeCalc['tdee_kcal'];
        $itemRows = [];
        $nButir = 0;
        $nCocok = 0;
        $nKemungkinan = 0;
        $nTidakDitemukan = 0;
        $nVerifikasiManual = 0;
        $nButirTerpetakan = 0;
        $eTotalKlaim = 0.0;
        $eTotalTkpi = 0.0;
        $ccrAwal = '';
        $ccrAkhir = '';
        $isCompliant = false;
        $energyDiff = '';

        $jsonDiselamatkan = ($kondisi === 1 || $kondisi === 2)
            ? $this->geminiService->lastJsonRescued()
            : false;

        if ($errorType !== null || ! is_array($parsed) || ! isset($parsed['meals']) || ! is_array($parsed['meals'])) {
            $status = 'gagal';
            $errorType ??= 'json_invalid';
        } else {
            $status = 'berhasil';
            $urutan = 0;

            if ($kondisi === 3) {
                $allowedIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
                $validation = $this->validationService->validateStructureAndIds($parsed['meals'], $allowedIds);
                $recalc = $validation['valid'] ? $this->validationService->recalculate($parsed['meals'], $allFoods) : null;

                foreach ($parsed['meals'] as $meal) {
                    $mealTime = (string) ($meal['meal_time'] ?? '');
                    foreach ((array) ($meal['items'] ?? []) as $item) {
                        $urutan++;
                        $nButir++;
                        $foodId = (int) ($item['tkpi_food_id'] ?? 0);
                        $portion = (float) ($item['portion_gram'] ?? 0);
                        $claimed = (float) ($item['estimated_energy_kcal'] ?? 0);
                        $eTotalKlaim += $claimed;

                        /** @var TkpiFood|null $food */
                        $food = $allFoods->get($foodId);
                        $tkpiEnergy100g = $food ? (float) $food->energy_kcal : 0.0;
                        $tkpiEnergyItem = round(($portion / 100) * $tkpiEnergy100g, 2);
                        $eTotalTkpi += $tkpiEnergyItem;
                        $nButirTerpetakan++;
                        $nCocok++;

                        $ape = $tkpiEnergyItem > 0
                            ? round(abs($claimed - $tkpiEnergyItem) / $tkpiEnergyItem * 100, 4)
                            : null;

                        $itemRows[] = [
                            'run_id' => $runId,
                            'urutan' => $urutan,
                            'meal_time' => $mealTime,
                            'nama_model' => '',
                            'portion_gram' => $portion,
                            'energi_klaim_model' => $claimed,
                            'sumber_pemetaan' => 'id',
                            'tkpi_food_id' => $food?->id ?? '',
                            'tkpi_code' => $food?->food_code ?? '',
                            'food_name' => $food?->food_name ?? '',
                            'energi_tkpi_100g' => $tkpiEnergy100g,
                            'energi_tkpi_butir' => $tkpiEnergyItem,
                            'skor_kemiripan' => '',
                            'status_pencocokan' => 'cocok',
                            'keputusan_manual' => '',
                            'ape_persen' => $ape ?? '',
                        ];
                    }
                }

                $eTotalKlaim = round($eTotalKlaim, 2);
                $eTotalTkpi = round($eTotalTkpi, 2);
                $energyDiff = round($eTotalTkpi - $tdeeKcal, 2);
                $ccrData = $this->validationService->computeCcr($eTotalTkpi, $tdeeKcal);
                $ccrAwal = $this->validationService->initialCcrPercent() ?? $ccrData['ccr_percent'];
                $ccrAkhir = $ccrData['ccr_percent'];
                $isCompliant = $ccrData['is_compliant'];
            } else {
                foreach ($parsed['meals'] as $meal) {
                    $mealTime = (string) ($meal['meal_time'] ?? '');
                    foreach ((array) ($meal['items'] ?? []) as $item) {
                        $urutan++;
                        $nButir++;
                        $namaModel = (string) ($item['nama_bahan'] ?? $item['nama'] ?? '');
                        $portion = (float) ($item['berat_gram'] ?? $item['portion_gram'] ?? 0);
                        $claimed = (float) ($item['estimasi_energi_kcal'] ?? $item['estimated_energy_kcal'] ?? 0);
                        $eTotalKlaim += $claimed;

                        $match = $this->matchFoodName($namaModel, $allFoods);
                        $statusCocok = $match['status'];
                        $score = $match['score'];
                        /** @var TkpiFood|null $food */
                        $food = $match['food'];

                        $tkpiEnergy100g = $food ? (float) $food->energy_kcal : null;
                        $tkpiEnergyItem = ($food && $statusCocok === 'cocok')
                            ? round(($portion / 100) * (float) $food->energy_kcal, 2)
                            : null;

                        if ($statusCocok === 'cocok') {
                            $nCocok++;
                            $nButirTerpetakan++;
                            $eTotalTkpi += (float) $tkpiEnergyItem;
                        } elseif ($statusCocok === 'kemungkinan') {
                            $nKemungkinan++;
                        } elseif ($statusCocok === 'verifikasi manual') {
                            $nVerifikasiManual++;
                        } else {
                            $nTidakDitemukan++;
                        }

                        $ape = ($statusCocok === 'cocok' && $tkpiEnergyItem !== null && $tkpiEnergyItem > 0)
                            ? round(abs($claimed - $tkpiEnergyItem) / $tkpiEnergyItem * 100, 4)
                            : null;

                        $itemRows[] = [
                            'run_id' => $runId,
                            'urutan' => $urutan,
                            'meal_time' => $mealTime,
                            'nama_model' => $namaModel,
                            'portion_gram' => $portion,
                            'energi_klaim_model' => $claimed,
                            'sumber_pemetaan' => 'nama',
                            'tkpi_food_id' => $food?->id ?? '',
                            'tkpi_code' => $food?->food_code ?? '',
                            'food_name' => $food?->food_name ?? '',
                            'energi_tkpi_100g' => $tkpiEnergy100g ?? '',
                            'energi_tkpi_butir' => $tkpiEnergyItem ?? '',
                            'skor_kemiripan' => number_format($score, 4, '.', ''),
                            'status_pencocokan' => $statusCocok,
                            'keputusan_manual' => '',
                            'ape_persen' => $ape ?? '',
                        ];
                    }
                }

                $eTotalKlaim = round($eTotalKlaim, 2);
                $eTotalTkpi = round($eTotalTkpi, 2);
                $energyDiff = round($eTotalKlaim - $tdeeKcal, 2);
                $ccrData = $this->validationService->computeCcr($eTotalKlaim, $tdeeKcal);
                $ccrAwal = $this->validationService->initialCcrPercent() ?? $ccrData['ccr_percent'];
                $ccrAkhir = $ccrData['ccr_percent'];
                $isCompliant = $ccrData['is_compliant'];
            }
        }

        $retryId = $this->validationService->idRetryCount();
        $retryCcr = $this->validationService->ccrRetryCount();
        $retryTotal = $this->validationService->totalRetries();

        $runRow = [
            'run_id' => $runId,
            'kondisi' => $kondisi,
            'profile_id' => $profil['profile_id'],
            'gender' => $profil['gender'],
            'age' => $profil['age'],
            'weight_kg' => $profil['weight_kg'],
            'height_cm' => $profil['height_cm'],
            'activity_level' => $profil['activity_level'],
            'pal_factor' => $tdeeCalc['pal_factor'],
            'bmr_kcal' => $tdeeCalc['bmr_kcal'],
            'tdee_kcal' => $tdeeCalc['tdee_kcal'],
            'status' => $status,
            'error_type' => $errorType ?? '',
            'http_status' => $httpStatus ?? '',
            'started_at' => $startedAt,
            'duration_ms' => $durationMs,
            'api_requests' => $apiRequests,
            'json_diselamatkan' => $jsonDiselamatkan ? 'true' : 'false',
            'n_butir' => $status === 'berhasil' ? $nButir : '',
            'n_cocok' => $status === 'berhasil' ? $nCocok : '',
            'n_kemungkinan' => $status === 'berhasil' ? $nKemungkinan : '',
            'n_tidak_ditemukan' => $status === 'berhasil' ? $nTidakDitemukan : '',
            'n_verifikasi_manual' => $status === 'berhasil' ? $nVerifikasiManual : '',
            'n_butir_terpetakan' => $status === 'berhasil' ? $nButirTerpetakan : '',
            'e_total_klaim' => $status === 'berhasil' ? $eTotalKlaim : '',
            'e_total_tkpi' => $status === 'berhasil' ? $eTotalTkpi : '',
            'energy_diff' => $status === 'berhasil' ? $energyDiff : '',
            'ccr_awal' => $status === 'berhasil' ? $ccrAwal : '',
            'ccr_akhir' => $status === 'berhasil' ? $ccrAkhir : '',
            'is_compliant' => $status === 'berhasil' ? ($isCompliant ? 'true' : 'false') : '',
            'retry_id' => $retryId,
            'retry_ccr' => $retryCcr,
            'retry_total' => $retryTotal,
        ];

        return [
            'run_row' => $runRow,
            'item_rows' => $itemRows,
            'detail' => [
                'run' => $runRow,
                'items' => $itemRows,
                'raw_present' => $rawBody !== '',
            ],
        ];
    }

    /**
     * @param  Collection<int, TkpiFood>  $allFoods
     * @return array{status: string, score: float, food: TkpiFood|null}
     */
    private function matchFoodName(string $queryName, Collection $allFoods): array
    {
        $normalizedQuery = strtolower(trim(preg_replace('/[^a-z0-9\s]+/i', ' ', $queryName) ?? ''));
        $queryTokens = array_values(array_unique(array_filter(preg_split('/\s+/', $normalizedQuery) ?: [])));

        if ($queryTokens === []) {
            return ['status' => 'tidak ditemukan', 'score' => 0.0, 'food' => null];
        }

        if ($this->foodNameMatcher !== null && method_exists($this->foodNameMatcher, 'match')) {
            /** @var mixed $res */
            $res = $this->foodNameMatcher->match($queryName, $allFoods);
            if (is_array($res) && isset($res['status'])) {
                return [
                    'status' => (string) $res['status'],
                    'score' => (float) ($res['score'] ?? 0.0),
                    'food' => $res['food'] instanceof TkpiFood ? $res['food'] : null,
                ];
            }
        }

        $bestScore = 0.0;
        $scored = [];

        foreach ($allFoods as $food) {
            $candNorm = strtolower(trim(preg_replace('/[^a-z0-9\s]+/i', ' ', (string) $food->food_name) ?? ''));
            $candTokens = array_flip(array_filter(preg_split('/\s+/', $candNorm) ?: []));
            $matchedCount = 0;
            foreach ($queryTokens as $tok) {
                if (isset($candTokens[$tok])) {
                    $matchedCount++;
                }
            }
            $score = round($matchedCount / count($queryTokens), 4);
            if ($score > $bestScore) {
                $bestScore = $score;
            }
            if ($score > 0) {
                $scored[] = ['score' => $score, 'food' => $food];
            }
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        if ($bestScore >= 0.92) {
            $top = $scored[0];
            $tied = array_filter($scored, fn ($s) => abs($top['score'] - $s['score']) <= 0.02);
            if (count($tied) > 1) {
                return ['status' => 'verifikasi manual', 'score' => $top['score'], 'food' => $top['food']];
            }

            return ['status' => 'cocok', 'score' => $top['score'], 'food' => $top['food']];
        }

        if ($bestScore >= 0.75) {
            return ['status' => 'kemungkinan', 'score' => $bestScore, 'food' => $scored[0]['food'] ?? null];
        }

        return ['status' => 'tidak ditemukan', 'score' => $bestScore, 'food' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function writeCsv(string $path, array $rows): void
    {
        $fp = fopen($path, 'w');
        if ($fp === false) {
            return;
        }

        if ($rows !== []) {
            fputcsv($fp, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($fp, array_values($row));
            }
        }

        fclose($fp);
    }

    /**
     * @param  array<int, array<string, mixed>>  $runsRows
     * @param  array<int, array<string, mixed>>  $itemsRows
     * @return array<string, mixed>
     */
    private function buildSummary(array $runsRows, array $itemsRows, bool $isPilot): array
    {
        $byCond = [1 => [], 2 => [], 3 => []];
        foreach ($runsRows as $r) {
            $c = (int) ($r['kondisi'] ?? 0);
            if (isset($byCond[$c])) {
                $byCond[$c][] = $r;
            }
        }

        $summaryCond = [];
        foreach ([1, 2, 3] as $c) {
            $rows = $byCond[$c];
            $successRows = array_filter($rows, fn ($r) => ($r['status'] ?? '') === 'berhasil');
            $jsonInvalid = count(array_filter($rows, fn ($r) => ($r['error_type'] ?? '') === 'json_invalid'));
            $jsonRescued = count(array_filter($rows, fn ($r) => ($r['json_diselamatkan'] ?? '') === 'true'));
            $compliant = count(array_filter($successRows, fn ($r) => ($r['is_compliant'] ?? '') === 'true'));
            $ccrs = array_values(array_filter(array_map(fn ($r) => is_numeric($r['ccr_akhir'] ?? null) ? (float) $r['ccr_akhir'] : null, $successRows), fn ($v) => $v !== null));

            $summaryCond[$c] = [
                'total_runs' => count($rows),
                'berhasil' => count($successRows),
                'gagal' => count($rows) - count($successRows),
                'json_invalid' => $jsonInvalid,
                'json_diselamatkan' => $jsonRescued,
                'compliant_count' => $compliant,
                'ccr_mean' => $ccrs !== [] ? round(array_sum($ccrs) / count($ccrs), 2) : null,
                'ccr_min' => $ccrs !== [] ? min($ccrs) : null,
                'ccr_max' => $ccrs !== [] ? max($ccrs) : null,
            ];
        }

        return [
            'mode' => $isPilot ? 'pilot' : 'final',
            'total_runs_exported' => count($runsRows),
            'total_items_exported' => count($itemsRows),
            'per_kondisi' => $summaryCond,
        ];
    }
}
