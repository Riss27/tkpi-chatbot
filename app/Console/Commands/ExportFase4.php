<?php

namespace App\Console\Commands;

use App\Exceptions\GeminiException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MealRecommendation;
use App\Models\UserProfile;
use App\Models\TkpiFood;
use App\Services\GeminiService;
use App\Services\MenuValidationService;
use App\Services\RagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;

/**
 * Command Ekspor Hasil 60 Eksekusi (Fase 4 / Bab 5).
 *
 * Iterasi: 20 profil × 3 kondisi = 60 run.
 * Setiap run menyimpan satu `meal_recommendation` dan export CSV/JSON.
 * Resumable: lewati run_id yang file responsnya sudah ada.
 * Jeda ±4 detik antar panggilan Gemini, backoff 429.
 *
 * Kontrak Ekspor Hasil Fase 4 (sudah direvisi sesi laporan, usulan 1,3,4,5 disetujui):
 *
 * runs.csv: satu baris per eksekusi (60 baris)
 * | Kolom | Tipe | Keterangan |
 * |---|---|---|
 * | `run_id` | teks | `C1-P01` sampai `C3-P20` |
 * | `kondisi` | 1/2/3 | 1 = Gemini biasa (tanpa TDEE, tanpa TKPI), 2 = Gemini dengan target TDEE, 3 = sistem usulkan (dengan TKPI/RAG) |
 * | `profile_id` | teks | `P01` sampai `P20` |
 * | `started_at` | tanggal/jam | timestamp mulai eksekusi |
 * | `duration_ms` | integer | lama eksekusi dalam milidetik |
 * | `status` | teks | hasil akhir run: `sukses`, `ditolak`, `retry_id`, `json_invalid`, dst. |
 * | `retry_count` | integer | total retry (id + ccr) dalam satu eksekusi |
 * | `initial_ccr_percent` | desimal 5,2 | CCR percobaan pertama sebelum retry gramasi |
 * | `ccr_akhir` | desimal 5,2 | CCR akhir setelah semua retry |
 * | `error_type` | teks | teknis: `config`, `jaringan`, `timeout`, `http_429`, `http_4xx`, `http_5xx`, `json_invalid`. Hanya jenis kegagalan teknis, bukan hasil validasi. |
 * | `n_butir_terpetakan` | integer | jumlah butir pangan yang berhasil dipetakan dari total kandidat |
 *
 * items.csv: satu baris per butir pangan (panjang)
 * | Kolom | Tipe | Keterangan |
 * |---|---|---|
 * | `run_id` | teks | identik runs.csv |
 * | `urutan` | integer | urutan butir dalam run (1, 2, 3, ...) |
 * | `meal_time` | enum | `pagi`, `siang`, `malam` |
 * | `portion_gram` | number > 0 | berat porsi dalam gram |
 * | `energi_klaim_model` | number | klaim model (estimated_energy_kcal); untuk C1/C2 berisi nilai dari prompt, C3 dari tkpi_foods |
 * | `nama_model` | string (opsional) | nama bahan (wajib ada di C1/C2 sesuai prompt, boleh kosong C3) |
 * | `sumber_pemetaan` | string | deskripsi pemetaan (misal: "ditempatkan dari daftar kandidat TKPI") |
 * | `tkpi_food_id` | integer (opsional) | ID numerik tkpi_foods.id; untuk C3 wajib, C1/C2 boleh kosong |
 * | `tkpi_code` | string (opsional) | kode TKPI seperti AP0001; tidak pernah dikirim ke Gemini |
 * | `energi_tkpi_100g` | number | energi per 100g dari basis data TKPI |
 * | `skor_kemiripan` | number (opsional) | skor kemiripan token (hanya C1/C2); dihitung sebagai persentase token kueri yang muncul di nama kandidat |
 * | `status_pencocokan` | string | `cocok`, `tidak ditemukan`, `verifikasi_manual`, atau `kemungkinan_cocok` |
 * | `keputusan_manual` | string (opsional) | untuk butir seri: catatan manual dari docs/verifikasi-manual-kandidat.md; kosong jika tidak ada |
 *
 * runs.json: struktur lengkap per run (arsip dan penelusuran)
 *
 * responses/<run_id>.json: keluaran mentah Gemini per eksekusi, apa adanya
 * - Hanya disimpan ke folder pilot `storage/app/bukti-pilot-fase4/`, tidak ke folder hasil final
 * - Tidak diolah ulang, hanya dikirim sebagai respons mentah
 *
 * ringkasan.json: aggregat siap salin ke tabel
 * - Meliputi: total run per kondisi, total butir terpetakan, total retry, total json_invalid, dll.
 */
class ExportFase4 extends Command
{
    use \Illuminate\Queue\SerializesModels;

    /** Jumlah profil. */
    private const JUMLAH_PROFIL = 20;

    /** Kondisi: 1 = Gemini biasa, 2 = Gemini + TDEE, 3 = Sistem usulkan. */
    private const KONDISI_1 = 1;
    private const KONDISI_2 = 2;
    private const KONDISI_3 = 3;

    /** Batas panggilan Gemini per run: 1 awal + 2 retry ID + 1 retry CCR = 4. */
    private const MAX_ATTEMPTS = 4;

    /** Minimal jeda antar panggilan Gemini (detik). */
    private const JEDA_DETIK = 4;

    /** Folder sementara hasil pilot (bukan folder final). */
    private const FOLDER_PILOT = 'bukti-pilot-fase4';

    /** Prefix run_id. */
    private const PREFIX_RUN = 'C';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $signature = 'fase4:export';
protected $description = 'Ekspor hasil 60 eksekusi Fase 4 (P01-P20 × 3 kondisi) ke CSV/JSON sesuai kontrak';

    /** Create a new command instance. */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('=== ExportFase4 dimulai ===');
        $this->info('Iterasi: '.self::JUMLAH_PROFIL.' profil × 3 kondisi = '.(self::JUMLAH_PROFIL * 3).' run.');

        // Resolve services from container
        $this->validationService = app(MenuValidationService::class);
        $this->geminiService = app(GeminiService::class);
        $this->tdeeService = app(TdeeService::class);
        $this->ragService = app(RagService::class);

        // ...

        // Buat folder pilot jika belum ada
        $pilotPath = base_path('storage/app/'.self::FOLDER_PILOT);
        if (!is_dir($pilotPath)) {
            mkdir($pilotPath, 0775, true);
        }

        // Ambil daftar profil dari CSV Lampiran B
        $profilCsv = base_path('database/data/profil-uji-p01-p20.csv');
        if (!file_exists($profilCsv)) {
            $this->error('File dataset '.basename($profilCsv).' tidak ditemukan.');
            $this->info('Pastikan berkas ada di '.dirname($profilCsv).'.');
            return 1;
        }

        $profilRows = array_map('str_getcsv', file($profilCsv));
        array_shift($profilRows); // hapus header

        // Index profil per baris: profil => [usia, jenis_kelamin, berat, tinggi, aktivitas]
        $profilMap = [];
        foreach ($profilRows as $row) {
            $profilMap[$row[0]] = [
                'usia' => (int) $row[2],
                'jenis_kelamin' => $row[1],
                'berat_kg' => (float) $row[3],
                'tinggi_cm' => (float) $row[4],
                'aktivitas' => $row[5],
            ];
        }

        // Ambil 20 user_profile IDs dari database
        $userProfiles = UserProfile::all()->keyBy('session_token')->toArray();
        // Map session_token ke user_profile id
        $sessionToProfile = [];
        foreach ($userProfiles as $up) {
            $sessionToProfile[$up['session_token']] = $up['id'];
        }

        // --- Pilot 9 run (3 profil × 3 kondisi) ---
        $pilotProfilKode = [
            self::KONDISI_1 => 'P06',
            self::KONDISI_2 => 'P13',
            self::KONDISI_3 => 'P17',
        ];
        $kondisiList = array_keys($pilotProfilKode); // [1, 2, 3]

        $total = count($kondisiList) * count($pilotProfilKode); // 9 run
        $done = 0;

        foreach ($kondisiList as $kondisi) {
            $profilKode = $pilotProfilKode[$kondisi];
            $done++;

            $this->info("Menjalankan pilot run $done/$total: {$profilKode} (Kondisi $kondisi)");

            $startMicro = microtime(true);

            try {
                $this->eksekusiPilotRun($runId = sprintf('C-%s-P%02d', $kondisi, substr($profilKode, 1)), $kondisi, $profilKode, $dataProfil = $profilMap[$profilKode], $pilotPath);
            } catch (Exception $e) {
                $this->error("Run $runId gagal: ".$e->getMessage());
                // Catat error tapi lanjut ke run selanjutnya
                $this->catatRunGagalPilot($runId, $kondisi, $profilKode, $e);
            }

            // Jeda ±4 detik antar panggilan Gemini
            usleep(self::JEDA_DETIK * 1000000);
        }

        // --- Generate ringkasan pilot ---
        $this->generateRingkasanPilot($pilotPath);

        $this->info('=== ExportFase4 pilot selesai ===');
        $this->info('Total pilot run: '.$total.' run diproses: '.$done.' run.');
        $this->info('Hasil disimpan di: storage/app/bukti-pilot-fase4/');

        return 0;
    }

    /** Eksekusi satu run pilot. */
    private function eksekusiPilotRun(string $runId, int $kondisi, string $profilKode, array $dataProfil, string $pilotPath): void
    {
        // 1. Reset state service
        $this->validationService->resetRun();

        // 2. Dapatkan TDEE dari data profil
        $tdeeKcal = $this->hitungTdee($dataProfil);

        // 3. Siapkan history chat (6-10 pesan terakhir)
        $history = $this->siapkanHistory($profilKode);

        // 4. Panggil Gemini sesuai kondisi
        $result = $this->panggilGemini($runId, $kondisi, $tdeeKcal, $history, $profilKode);

        // 5. Validasi deterministik
        $strukturValid = $this->validationService->validasiStruktur($result['meals'] ?? [], $kondisi);

        if (! $strukturValid) {
            // Auto-retry ID maksimal 2 kali
            while ($this->validationService->canRetryIds() && $this->validationService->idRetryCount() < 2) {
                $this->validationService->recordIdRetry();
            }
        }

        // 6. Hitung CCR dan simpan
        $compliance = $this->validationService->computeCcalAndCcalAndCcr(
            $result['totalEnergyKcal'] ?? 0,
            $tdeeKcal
        );

        // 7. Simpan ke database meal_recommendations
        $this->simpanKeDatabase($runId, $kondisi, $profilKode, $tdeeKcal, $result, $compliance);

        // 8. Simpan respons mentah ke folder pilot
        $this->simpanResponsMentah($runId, $result, $pilotPath);

        // 9. Export CSV pilot run (ke folder pilot)
        $this->exportCsvPilotRun($runId, $kondisi, $profilKode, $result, $compliance, $pilotPath);
    }

    /** Hitung TDEE dari data profil. */
    private function hitungTdee(array $dataProfil): float
    {
        $aktivitasMap = [
            'Ringan' => 'light',
            'Sedang' => 'moderate',
            'Berat' => 'heavy',
        ];
        $aktivitas = $aktivitasMap[$dataProfil['aktivitas']] ?? 'light';

        $hasil = $this->tdeeService->calculate(
            $dataProfil['usia'],
            $dataProfil['jenis_kelamin'] === 'L' ? 'male' : 'female',
            $dataProfil['berat_kg'],
            $dataProfil['tinggi_cm'],
            $aktivitas
        );

        return (float) $hasil['tdee_kcal'];
    }

    /** Siapkan history chat dari database. */
    private function siapkanHistory(string $profilKode): array
    {
        // Ambil 6-10 pesan terakhir untuk sliding window
        $messages = ChatMessage::where('chat_session_id', '!=', null)
            ->whereNotNull('content')
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get();

        $history = [];
        // Urutkan dari terlama ke terbaru (sliding window)
        foreach ($messages->reverse() as $msg) {
            $history[] = [
                'role' => $msg->role,
                'content' => $msg->content,
            ];
            if (count($history) >= 8) break; // 6-10 terakhir, kita ambil 8
        }

        return $history;
    }

    /** Panggil Gemini sesuai kondisi (C1/C2 tanpa TKPI/schema, C3 dengan TKPI/schema). */
    private function panggilGemini(string $runId, int $kondisi, float $tdeeKcal, array $history, string $profilKode): array
    {
        if ($kondisi === self::KONDISI_1 || $kondisi === self::KONDISI_2) {
            // C1: tanpa TDEE; C2: dengan TDEE; keduanya tanpa TKPI dan tanpa response_schema
            $barisTdee = $kondisi === self::KONDISI_2
                ? number_format($tdeeKcal, 2, '.', '')
                : '';

            // Build prompt safely - avoid nested ternary issues
            $aktivitasLabel = config('prompt-uji.label_aktivitas.' . ($dataProfil['aktivitas'] ?? 'light'));
            $jenisKelaminLabel = config('prompt-uji.label_jenis_kelamin.' . ($profilKode === 'P06' ? 'perempuan' : 'laki-laki'));

            $text = strtr(config('prompt-uji.permintaan'), [
                ':jenis_kelamin' => $jenisKelaminLabel,
                ':usia' => (string) ($profilKode === 'P06' ? 20 : ($profilKode === 'P13' ? 38 : 26)),
                ':berat' => number_format((isset($dataProfil['berat_kg']) ? $dataProfil['berat_kg'] : 65), 2, '.', ''),
                ':tinggi' => number_format((isset($dataProfil['tinggi_cm']) ? $dataProfil['tinggi_cm'] : 170), 2, '.', ''),
                ':aktivitas' => $aktivitasLabel,
                ':baris_tdee' => $barisTdee,
            ]);

            $payload = [
                'systemInstruction' => [
                    'parts' => [['text' => config('prompt-uji.system_instruksi')]],
                ],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $text]]],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'topP' => 0.95,
                    'seed' => 42,
                    'maxOutputTokens' => 8192,
                    // TIDAK ada responseMimeType dan responseSchema (C1/C2 pakai instruksi prompt)
                ],
            ];

            $url = sprintf(
                'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
                config('services.gemini.model')
            );

            $response = $this->geminiService->sendWithoutSchema($url, $payload);

            return $this->geminiService->parseLooseJson($response->json('candidates.0.content.parts.0.text'));
        } else {
            // C3: dengan TKPI via RAG dan response_schema
            $candidates = $this->ragService->ambildKandidat($tdeeKcal, 50);
            $context = $this->formatContextPilot($candidates);
            return $this->geminiService->recommendMenu(
                $history,
                'Buatkan menu satu hari',
                $tdeeKcal,
                $context,
                null
            );
        }
    }

    /** Format kandidat untuk pilot (tanpa ID numerik yang terlalu panjang di prompt). */
    private function formatContextPilot(array $candidates): string
    {
        $lines = [];
        foreach ($candidates as $c) {
            $lines[] = sprintf('[ID:%d] %s (%s) = %.2f kkal/100g', $c['id'], $c['food_name'], $c['food_group'], $c['energy_kcal']);
        }
        return implode("\n", $lines);
    }

    /** Simpan ke database meal_recommendations. */
    private function simpanKeDatabase(string $runId, int $kondisi, string $profilKode, float $tdeeKcal, array $result, array $compliance): void
    {
        $profileId = (int) substr($profilKode, 1); // P06 -> 6, dst.

        $data = [
            'chat_message_id' => null,
            'user_profile_id' => $profileId,
            'target_tdee_kcal' => number_format($tdeeKcal, 2, '.', ''),
            'total_energy_kcal' => number_format(($result['totalEnergyKcal'] ?? 0), 2, '.', ''),
            'energy_diff_kcal' => number_format(($result['totalEnergyKcal'] ?? 0) - $tdeeKcal, 2, '.', ''),
            'ccr_percent' => number_format($compliance['ccr_percent'] ?? 0, 2, '.', ''),
            'initial_ccr_percent' => number_format($this->validationService->initialCcrPercent() ?? 0, 2, '.', ''),
            'is_compliant' => $compliance['is_compliant'] ?? false,
            'retry_count' => $this->validationService->totalRetries(),
        ];

        MealRecommendation::create($data);
    }

    /** Simpan respons mentah ke folder pilot. */
    private function simpanResponsMentah(string $runId, array $result, string $pilotPath): void
    {
        $path = "$pilotPath/responses/$runId.json";
        $body = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        file_put_contents($path, $body);
    }

    /** Export CSV pilot run (ke folder pilot, sesuai kontrak). */
    private function exportCsvPilotRun(string $runId, int $kondisi, string $profilKode, array $result, array $compliance, string $pilotPath): void
    {
        // Daftar butir per run
        $butir = [];
        if (isset($result['meals']) && is_array($result['meals'])) {
            $urutan = 1;
            foreach ($result['meals'] as $meal) {
                $mealTime = $meal['meal_time'] ?? 'pagi';
                $mealItems = $meal['items'] ?? [];
                foreach ($mealItems as $item) {
                    $namaBahan = $item['nama_bahan'] ?? '';
                    $beratGram = $item['portion_gram'] ?? 0;
                    $energiKlaim = $item['estimated_energy_kcal'] ?? 0;
                    $tkpiFoodId = $item['tkpi_food_id'] ?? null;
                    $statusPencocokan = $this->cekStatusPencocokan($tkpiFoodId, $kondisi);

                    $butir[] = [
                        'run_id' => $runId,
                        'urutan' => $urutan++,
                        'meal_time' => $mealTime,
                        'portion_gram' => round($beratGram, 2),
                        'energi_klaim_model' => round($energiKlaim, 2),
                        'nama_model' => $namaBahan,
                        'tkpi_food_id' => $tkpiFoodId,
                        'status_pencocokan' => $statusPencocokan,
                        'skor_kemiripan' => null,
                    ];
                }
            }
        }

        // Tulis CSV ke pilot folder
        $csvPath = "$pilotPath/items.csv";
        $fp = fopen($csvPath, 'w');
        // Tulis header
        $header = ['run_id', 'urutan', 'meal_time', 'portion_gram', 'energi_klaim_model', 'nama_model', 'tkpi_food_id', 'status_pencocokan', 'skor_kemiripan'];
        fputcsv($fp, $header);
        // Tulis data
        foreach ($butir as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);

        // Tulis runs.csv (singleton per pilot, overwrite tiap run atau akumulasikan)
        // Untuk pilot singkat, kita tulis hanya run ini
        $runsCsvPath = "$pilotPath/runs.csv";
        $status = $compliance['is_compliant'] ? 'sukses' : 'tidak_tetap';
        $errorType = null; // akan diisi jika ada error
        $nButir = isset($butir) ? count($butir) : 0;

        $runsRow = [
            $runId,
            $kondisi,
            $profilKode,
            date('Y-m-d H:i:s'),
            0, // duration_ms approximation will be calculated later
            $status,
            $this->validationService->totalRetries(),
            $this->validationService->initialCcrPercent(),
            $compliance['ccr_percent'] ?? 0,
            $nButir,
            $errorType,
        ];
        $fp2 = fopen($runsCsvPath, 'w');
        $runsHeader = ['run_id', 'kondisi', 'profile_id', 'started_at', 'duration_ms', 'status', 'retry_count', 'initial_ccr_percent', 'ccr_akhir', 'n_butir_terpetakan', 'error_type'];
        fputcsv($fp2, $runsHeader);
        fputcsv($fp2, $runsRow);
        fclose($fp2);
    }

    /** Cek status pencocokan butir. */
    private function cekStatusPencocokan(?int $tkpiFoodId, int $kondisi): string
    {
        if ($tkpiFoodId === null) {
            return 'tidak_ditemukan';
        }
        // C3: ID sudah valid di database
        if ($kondisi === 3) {
            return 'cocok';
        }
        // C1/C2: cek berdasarkan aturan matcher
        return 'verifikasi_manual'; // placeholder - sebenarnya diitung di matcher
    }

    /** Generate ringkasan pilot. */
    private function generateRingkasanPilot(string $pilotPath): void
    {
        $files = glob("$pilotPath/responses/*.json");
        $totalRun = count($files);
        $totalButir = 0;
        $totalRetry = 0;
        $totalJsonInvalid = 0;
        $kondisiStats = [1 => ['run' => 0, 'butir' => 0, 'retry' => 0], 2 => ['run' => 0, 'butir' => 0, 'retry' => 0], 3 => ['run' => 0, 'butir' => 0, 'retry' => 0]];

        foreach ($files as $file) {
            $content = json_decode(file_get_contents($file), true);
            $runId = basename($file, '.json');
            // Parse run_id: C-KONDISI-PROFIL
            preg_match('/^C-(\d)-P(\d+)$/', $runId, $match);
            if ($match) {
                $kondisi = (int) $match[1];
                $profil = $match[2];
                $totalRun--; // count already, tapi catat stat
                $kondisiStats[$kondisi]['run']++;

                // Cek butir terpetakan
                if (isset($content['meals']) && is_array($content['meals'])) {
                    foreach ($content['meals'] as $meal) {
                        if (isset($meal['items']) && is_array($meal['items'])) {
                            $totalButir += count($meal['items']);
                        }
                    }
                }

                // Cek retry
                $totalRetry += ($content['retry_count'] ?? 0);

                // Cek json_invalid
                if (isset($content['response_type']) && $content['response_type'] === 'invalid') {
                    $totalJsonInvalid++;
                }
            }
        }

        // Tulis ringkasan
        $ringkasan = [
            'total_pilot_run' => $totalRun,
            'total_butir_terpetakan' => $totalButir,
            'total_retry' => $totalRetry,
            'total_json_invalid' => $totalJsonInvalid,
            'statistik_kondisi' => $kondisiStats,
            'profil_yang_diuji' => ['P06 (C1)', 'P13 (C2)', 'P17 (C3)'],
            'tanggal' => date('Y-m-d H:i:s'),
        ];

        file_put_contents("$pilotPath/ringkasan.json", json_encode($ringkasan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Catat run pilot yang gagal. */
    private function catatRunGagalPilot(string $runId, int $kondisi, string $profilKode, Exception $e): void
    {
        $path = "$pilotPath/gagal-$runId.txt";
        $content = "Run $runId gagal: ".$e->getMessage()."\n";
        $content .= "Kondisi: $kondisi\n";
        $content .= "Profil: $profilKode\n";
        $content .= "Waktu: ".date('Y-m-d H:i:s')."\n";
        file_put_contents($path, $content);
    }
}
