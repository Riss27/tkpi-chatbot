<?php

namespace App\Http\Controllers;

use App\Exceptions\GeminiException;
use App\Http\Requests\SendChatMessageRequest;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MealRecommendation;
use App\Models\UserProfile;
use App\Services\GeminiService;
use App\Services\MenuValidationService;
use App\Services\RagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Alur UC-02 (rekomendasi menu) dan UC-04 (riwayat sesi) pada Prototipe 2.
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

    /** Kunci Laravel session untuk sesi obrolan yang sedang dibuka. */
    private const ACTIVE_SESSION_KEY = 'chat_session_id';

    /** Penanda "percakapan baru" yang belum punya baris di basis data. */
    private const NEW_SESSION = 0;

    public function __construct(
        private readonly RagService $ragService,
        private readonly GeminiService $geminiService,
        private readonly MenuValidationService $validationService,
    ) {}

    /**
     * Tampilkan halaman chatbot: daftar sesi milik token aktif, sesi yang
     * dipilih, dan seluruh pesannya.
     *
     * `?baru=1` menandakan percakapan baru yang belum punya baris di basis
     * data; barisnya dibuat saat pesan pertama dikirim agar tidak ada sesi
     * kosong yang menumpuk di riwayat.
     */
    public function index(Request $request): Response
    {
        $profile = $this->currentProfile($request);

        $sessions = $profile
            ? $profile->chatSessions()
                ->withCount('messages')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $active = $profile ? $this->activeSession($request, $profile) : null;

        // Eager loading dipakai agar daftar pesan beserta kartu menu tidak
        // memicu kueri per pesan (N+1).
        $messages = $active
            ? $active->messages()
                ->with('mealRecommendation.items.tkpiFood')
                ->orderBy('id')
                ->get()
            : collect();

        return Inertia::render('ChatPage', [
            'hasProfile' => $profile !== null,
            'sessionTitle' => $active?->title,
            'activeSessionId' => $active?->id,
            'sessions' => $sessions->map(fn (ChatSession $session) => [
                'id' => $session->id,
                'title' => $session->title,
                'messages_count' => (int) $session->messages_count,
                'updated_at' => $session->updated_at?->toIso8601String(),
            ])->values(),
            'messages' => $this->presentMessages($messages),
        ]);
    }

    /**
     * Buka satu sesi riwayat. Kepemilikan diverifikasi lewat profil dan token
     * sesi; sesi milik pengunjung lain ditolak 403.
     */
    public function show(Request $request, ChatSession $chatSession): RedirectResponse
    {
        $profile = $this->currentProfile($request);

        if (! $profile) {
            return redirect()
                ->route('profile.show')
                ->with('error', 'Lengkapi profil terlebih dahulu untuk membuka riwayat sesi.');
        }

        abort_unless($this->ownsSession($profile, $chatSession), 403);

        $request->session()->put(self::ACTIVE_SESSION_KEY, $chatSession->id);

        return redirect()->route('chat.index');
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
        $session = $this->sessionForWrite($request, $profile, $userMessage);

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
        $session->touch();

        $tdee = (float) $profile->tdee_kcal;
        $candidates = $this->ragService->retrieve($tdee);
        $context = $this->ragService->buildContext($candidates);
        $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
        $foodsById = $candidates->keyBy('id');

        $correction = null;
        $attempt = 0;

        // CCR awal dihitung dari percobaan pertama, jadi catatan eksekusi
        // sebelumnya harus dibersihkan lebih dulu.
        $this->validationService->resetRun();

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
                $session->touch();

                return redirect()->route('chat.index');
            }

            $structure = $this->validationService->validateStructureAndIds($result['meals'], $candidateIds);

            if (! $structure['valid']) {
                if (! $this->validationService->canRetryIds()) {
                    $this->logRejectedResponse($profile, $structure, $attempt);

                    return back()->with(
                        'error',
                        'Menu tidak dapat disusun karena model tidak menghasilkan bahan pangan yang valid. Silakan coba lagi.',
                    );
                }

                $this->validationService->recordIdRetry();
                $correction = $this->validationService->buildIdFeedback($structure);

                continue;
            }

            $calculated = $this->validationService->recalculate($result['meals'], $foodsById);
            $compliance = $this->validationService->computeCcr($calculated['total_kcal'], $tdee);

            // Toleransi terlampaui: satu kesempatan memperbaiki gramasi.
            if (! $compliance['is_compliant'] && $this->validationService->canRetryCcr()) {
                $this->validationService->recordCcrRetry();
                $correction = $this->validationService->buildCcrFeedback(
                    $calculated['total_kcal'],
                    $tdee,
                    $compliance['ccr_percent'],
                );

                continue;
            }

            try {
                $this->persistReply($session, $profile, $result, $calculated, $compliance, $this->validationService->totalRetries());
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
                'initial_ccr_percent' => $this->validationService->initialCcrPercent(),
                'is_compliant' => $compliance['is_compliant'],
                'retry_count' => $retryCount,
            ]);

            $recommendation->items()->createMany($calculated['items']);
            $session->touch();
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
     * Sesi yang sedang dibuka pengguna.
     *
     * Urutan penentuan: `?baru=1` (sengaja kosong), sesi tersimpan di Laravel
     * session, lalu sesi terbaru milik profil. Sesi milik pengunjung lain
     * tidak pernah dipilih walau ID-nya tersimpan.
     */
    private function activeSession(Request $request, UserProfile $profile): ?ChatSession
    {
        if ($request->boolean('baru')) {
            $request->session()->put(self::ACTIVE_SESSION_KEY, self::NEW_SESSION);

            return null;
        }

        $storedId = $request->session()->get(self::ACTIVE_SESSION_KEY);

        // Penanda percakapan baru: tetap kosong sampai pesan pertama dikirim.
        if ($storedId !== null && (int) $storedId === self::NEW_SESSION) {
            return null;
        }

        if ($storedId) {
            $session = $profile->chatSessions()->whereKey($storedId)->first();

            if ($session) {
                return $session;
            }
        }

        $latest = $profile->chatSessions()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        if ($latest) {
            $request->session()->put(self::ACTIVE_SESSION_KEY, $latest->id);
        }

        return $latest;
    }

    /**
     * Sesi tujuan penyimpanan pesan. Bila belum ada sesi aktif, satu sesi
     * baru dibuat dengan judul dari pesan pertama pengguna.
     */
    private function sessionForWrite(Request $request, UserProfile $profile, string $firstMessage): ChatSession
    {
        $storedId = $request->session()->get(self::ACTIVE_SESSION_KEY);

        if ($storedId !== null && (int) $storedId !== self::NEW_SESSION) {
            $session = $profile->chatSessions()->whereKey($storedId)->first();

            if ($session) {
                return $session;
            }
        }

        $session = $profile->chatSessions()->create([
            'session_token' => $profile->session_token,
            'title' => Str::limit($firstMessage, 60),
        ]);

        $request->session()->put(self::ACTIVE_SESSION_KEY, $session->id);

        return $session;
    }

    private function ownsSession(UserProfile $profile, ChatSession $chatSession): bool
    {
        return $chatSession->user_profile_id === $profile->id
            && hash_equals((string) $chatSession->session_token, (string) $profile->session_token);
    }

    /**
     * Bentuk data pesan untuk halaman React.
     *
     * @param  Collection<int, ChatMessage>  $messages
     * @return Collection<int, array<string, mixed>>
     */
    private function presentMessages(Collection $messages): Collection
    {
        return $messages->map(fn (ChatMessage $message) => [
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
        ])->values();
    }
}
