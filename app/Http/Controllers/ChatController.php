<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiException;
use App\Http\Requests\SendChatMessageRequest;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MealRecommendation;
use App\Models\TkpiFood;
use App\Models\UserProfile;
use App\Services\GeminiService;
use App\Services\MenuValidationService;
use App\Services\RagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Alur UC-02 dengan validasi penuh (Prototipe 2):
 * profil -> kandidat TKPI -> Gemini -> validasi ID -> hitung ulang -> CCR.
 *
 * Angka yang disimpan dan ditampilkan selalu hasil hitung backend. Klaim
 * model hanya dicatat pada llm_claimed_energy_kcal untuk audit.
 */
class ChatController extends Controller
{
    /**
     * Batas keras jumlah panggilan Gemini per permintaan.
     * 1 permintaan awal + 2 retry ID + 1 retry CCR = 4.
     */
    private const MAX_ATTEMPTS = 4;

    public function __construct(
        private readonly RagService $ragService,
        private readonly GeminiService $geminiService,
        private readonly MenuValidationService $validationService,
    ) {}

    /**
     * Tampilkan halaman chatbot beserta riwayat sesi aktif.
     */
    public function index(Request $request): Response
    {
        $profile = $this->currentProfile($request);
        $session = $profile ? $this->currentSession($profile) : null;

        $messages = $session
            ? $session->messages()->with('mealRecommendation.items.tkpiFood')->orderBy('id')->get()
            : collect();

        return Inertia::render('ChatPage', [
            'hasProfile' => $profile !== null,
            'sessionTitle' => $session?->title,
            'messages' => $messages->map(fn (ChatMessage $message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'created_at' => $message->created_at?->toIso8601String(),
                'recommendation' => $message->mealRecommendation ? [
                    'target_tdee_kcal' => (float) $message->mealRecommendation->target_tdee_kcal,
                    'total_energy_kcal' => (float) $message->mealRecommendation->total_energy_kcal,
                    'energy_diff_kcal' => (float) $message->mealRecommendation->energy_diff_kcal,
                    'ccr_percent' => (float) $message->mealRecommendation->ccr_percent,
                    'is_compliant' => $message->mealRecommendation->is_compliant,
                    'retry_count' => $message->mealRecommendation->retry_count,
                    'meals' => $message->mealRecommendation->items
                        ->groupBy('meal_time')
                        ->map(fn ($items, $mealTime) => [
                            'meal_time' => $mealTime,
                            'items' => $items->map(fn ($item) => [
                                'food_name' => $item->tkpiFood->food_name,
                                'portion_gram' => (float) $item->portion_gram,
                                'energy_kcal' => (float) $item->calculated_energy_kcal,
                            ])->values(),
                        ])->values(),
                ] : null,
            ])->values(),
        ]);
    }

    /**
     * Proses satu permintaan rekomendasi menu sampai lolos validasi.
     */
    public function store(SendChatMessageRequest $request): RedirectResponse
    {
        $profile = $this->currentProfile($request);

        // Skenario alternatif 1 UC-02: pengguna meminta menu sebelum profil ada.
        if (! $profile) {
            return redirect()
                ->route('profile.show')
                ->with('error', 'Lengkapi profil terlebih dahulu agar target energi harian dapat dihitung.');
        }

        $userMessage = $request->validated('message');
        $session = $this->currentSession($profile, $userMessage);

        // Sliding window diambil SEBELUM pesan terbaru disimpan, lalu pesan
        // terbaru dikirim terpisah sebagai blok keempat agar tidak dobel.
        $history = $session->messages()
            ->orderByDesc('id')
            ->limit(config('rag.chat_history_limit'))
            ->get(['role', 'content'])
            ->reverse()
            ->map(fn (ChatMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->values()
            ->all();

        $session->messages()->create(['role' => 'user', 'content' => $userMessage]);

        $tdee = (float) $profile->tdee_kcal;
        $candidates = $this->ragService->retrieve($tdee);
        $context = $this->ragService->buildContext($candidates);
        $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
        $foodsById = $candidates->keyBy('id');

        $correction = null;
        $idRetries = 0;
        $ccrRetries = 0;
        $attempt = 0;

        while ($attempt < self::MAX_ATTEMPTS) {
            $attempt++;

            try {
                $result = $this->geminiService->recommendMenu(
                    history: $history,
                    userMessage: $userMessage,
                    tdeeKcal: $tdee,
                    context: $context,
                    correction: $correction,
                );
            } catch (GeminiException $e) {
                // NFR-04: kegagalan API tidak di-retry, langsung ditangani.
                Log::warning('Chat Gemini gagal: '.$e->getMessage(), ['profile_id' => $profile->id]);

                return back()->with('error', $e->getMessage());
            }

            // Penolakan sopan / penjelasan: tidak ada kartu menu, selesai.
            if ($result['response_type'] !== 'recommendation') {
                $session->messages()->create([
                    'role' => 'assistant',
                    'content' => $result['assistant_message'],
                ]);

                return redirect()->route('chat.index');
            }

            $structure = $this->validationService->validateStructureAndIds($result['meals'], $candidateIds);

            if (! $structure['valid']) {
                if ($idRetries >= MenuValidationService::MAX_ID_RETRIES) {
                    $this->logRejectedResponse($profile, $structure, $attempt);

                    return back()->with(
                        'error',
                        'Menu tidak dapat disusun karena model tidak menghasilkan bahan pangan yang valid. Silakan coba lagi.',
                    );
                }

                $idRetries++;
                $correction = $this->validationService->buildIdFeedback($structure);

                continue;
            }

            $calculated = $this->validationService->recalculate($result['meals'], $foodsById);
            $compliance = $this->validationService->computeCcr($calculated['total_kcal'], $tdee);

            // Toleransi terlampaui: satu kesempatan memperbaiki gramasi.
            if (! $compliance['is_compliant'] && $ccrRetries < MenuValidationService::MAX_CCR_RETRIES) {
                $ccrRetries++;
                $correction = $this->validationService->buildCcrFeedback(
                    $calculated['total_kcal'],
                    $tdee,
                    $compliance['ccr_percent'],
                );

                continue;
            }

            try {
                $this->persistReply($session, $profile, $result, $calculated, $compliance, $idRetries + $ccrRetries);
            } catch (Throwable $e) {
                Log::error('Chat: penyimpanan menu gagal.', [
                    'profile_id' => $profile->id,
                    'exception' => $e->getMessage(),
                ]);

                return back()->with('error', 'Menu tidak dapat disimpan. Silakan coba lagi.');
            }

            // CCR tetap di luar toleransi setelah retry: menu tetap disimpan
            // dan ditampilkan dengan penanda (SR-09).
            return redirect()->route('chat.index');
        }

        Log::warning('Chat: batas percobaan habis.', ['profile_id' => $profile->id]);

        return back()->with('error', 'Menu tidak dapat disusun setelah beberapa percobaan. Silakan coba lagi.');
    }

    /**
     * Simpan balasan asisten dan (bila ada) kartu menu tervalidasi.
     *
     * `calculated_energy_kcal` berasal dari perhitungan backend, sedangkan
     * `llm_claimed_energy_kcal` hanya untuk audit deviasi.
     *
     * @param  array{response_type: string, assistant_message: string, meals: array<int, mixed>}  $result
     * @param  array{items: array<int, array<string, mixed>>, total_kcal: float}  $calculated
     * @param  array{energy_diff_kcal: float, ccr_percent: float, is_compliant: bool}  $compliance
     */
    private function persistReply(
        ChatSession $session,
        UserProfile $profile,
        array $result,
        array $calculated,
        array $compliance,
        int $retryCount,
    ): void {
        DB::transaction(function () use ($session, $profile, $result, $calculated, $compliance, $retryCount) {
            $assistantMessage = $session->messages()->create([
                'role' => 'assistant',
                'content' => $result['assistant_message'],
            ]);

            $recommendation = MealRecommendation::create([
                'chat_message_id' => $assistantMessage->id,
                'user_profile_id' => $profile->id,
                'target_tdee_kcal' => (float) $profile->tdee_kcal,
                'total_energy_kcal' => $calculated['total_kcal'],
                'energy_diff_kcal' => $compliance['energy_diff_kcal'],
                'ccr_percent' => $compliance['ccr_percent'],
                'is_compliant' => $compliance['is_compliant'],
                'retry_count' => $retryCount,
            ]);

            $recommendation->items()->createMany($calculated['items']);
        });
    }

    /**
     * Catat respons yang ditolak setelah retry ID habis.
     *
     * Statistik ini menjadi bahan metrik "keberadaan pangan" (Persamaan 2.4)
     * pada Bab 5.
     *
     * @param  array<string, mixed>  $structure
     */
    private function logRejectedResponse(UserProfile $profile, array $structure, int $attempts): void
    {
        Log::warning('Chat: respons ditolak setelah retry ID habis.', [
            'profile_id' => $profile->id,
            'attempts' => $attempts,
            'total_ids' => $structure['total_ids'],
            'unknown_ids' => $structure['unknown_ids'],
            'outside_candidate_ids' => $structure['outside_candidate_ids'],
            'missing_meal_times' => $structure['missing_meal_times'],
            'short_meals' => $structure['short_meals'],
            'invalid_portions' => count($structure['invalid_portions']),
        ]);
    }

    private function currentProfile(Request $request): ?UserProfile
    {
        return UserProfile::where('session_token', $request->session()->get('session_token'))->first();
    }

    /**
     * Sesi aktif milik profil. Pengelolaan banyak sesi (UC-04) menyusul.
     */
    private function currentSession(UserProfile $profile, ?string $firstMessage = null): ChatSession
    {
        return $profile->chatSessions()->firstOrCreate(
            ['user_profile_id' => $profile->id],
            [
                'session_token' => $profile->session_token,
                'title' => Str::limit($firstMessage ?? 'Sesi rekomendasi menu', 60),
            ],
        );
    }
}
