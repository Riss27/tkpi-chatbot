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
 * Alur UC-02 Prototipe 1: profil -> kandidat TKPI (SQL RAG) -> Gemini
 * (Structured Output) -> simpan -> tampilkan.
 *
 * Validasi ID pangan dan hitung ulang energi belum ada di sini; keduanya
 * bagian Prototipe 2 (MenuValidationService).
 */
class ChatController extends Controller
{
    public function __construct(
        private readonly RagService $ragService,
        private readonly GeminiService $geminiService,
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
     * Proses satu permintaan rekomendasi menu.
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

        $candidates = $this->ragService->retrieve((float) $profile->tdee_kcal);
        $context = $this->ragService->buildContext($candidates);

        try {
            $result = $this->geminiService->recommendMenu(
                history: $history,
                userMessage: $userMessage,
                tdeeKcal: (float) $profile->tdee_kcal,
                context: $context,
            );
        } catch (GeminiException $e) {
            // NFR-04: kegagalan API ditangani, tidak ada balasan asisten palsu.
            Log::warning('Chat Gemini gagal: '.$e->getMessage(), ['profile_id' => $profile->id]);

            return back()->with('error', $e->getMessage());
        }

        try {
            $this->persistReply($session, $profile, $result);
        } catch (Throwable $e) {
            // Prototipe 1 tidak memeriksa tkpi_food_id. Bila model mengarang ID,
            // foreign key menolak dan seluruh balasan dibatalkan (rollback).
            // Kejadian ini dicatat sebagai temuan untuk Bab 5.
            $this->logPersistFailure($e, $result, $profile);

            return back()->with('error', 'Menu tidak dapat disimpan. Silakan coba lagi.');
        }

        return redirect()->route('chat.index');
    }

    /**
     * Simpan balasan asisten; kartu menu hanya dibuat bila tipenya rekomendasi.
     *
     * Prototipe 1: seluruh angka energi berasal dari estimasi Gemini.
     * Nilai ini sementara dan akan diganti hasil hitung ulang TKPI pada
     * Prototipe 2 (MenuValidationService).
     *
     * @param  array{response_type: string, assistant_message: string, meals: array<int, mixed>}  $result
     */
    private function persistReply(ChatSession $session, UserProfile $profile, array $result): void
    {
        DB::transaction(function () use ($session, $profile, $result) {
            $assistantMessage = $session->messages()->create([
                'role' => 'assistant',
                'content' => $result['assistant_message'],
            ]);

            // response_type "explanation": tidak ada kartu menu, sesuai
            // kardinalitas 1:0..1 pada Tabel 4.8.
            if ($result['response_type'] !== 'recommendation') {
                return;
            }

            $items = collect($result['meals'])
                ->flatMap(fn (array $meal) => collect($meal['items'] ?? [])
                    ->map(fn (array $item) => [
                        'tkpi_food_id' => (int) $item['tkpi_food_id'],
                        'meal_time' => $meal['meal_time'],
                        'portion_gram' => (float) $item['portion_gram'],
                        'llm_claimed_energy_kcal' => (float) $item['estimated_energy_kcal'],
                        // Prototipe 1: sementara, diganti hasil hitung ulang
                        // TKPI (portion_gram / 100 * energy_kcal) di Prototipe 2.
                        'calculated_energy_kcal' => (float) $item['estimated_energy_kcal'],
                    ]));

            $totalEnergy = (float) $items->sum('llm_claimed_energy_kcal');
            $targetTdee = (float) $profile->tdee_kcal;
            // Rumus (4.6) Bab 4. Nilainya indikatif karena totalnya masih
            // estimasi LLM, bukan hasil hitung ulang TKPI.
            $ccr = $targetTdee > 0
                ? max(0, (1 - abs($targetTdee - $totalEnergy) / $targetTdee) * 100)
                : 0.0;

            $recommendation = MealRecommendation::create([
                'chat_message_id' => $assistantMessage->id,
                'user_profile_id' => $profile->id,
                'target_tdee_kcal' => $targetTdee,
                'total_energy_kcal' => $totalEnergy,
                'energy_diff_kcal' => $totalEnergy - $targetTdee,
                'ccr_percent' => round($ccr, 2),
                'is_compliant' => $ccr >= 90,
                'retry_count' => 0,
            ]);

            $recommendation->items()->createMany($items->all());
        });
    }

    /**
     * Catat kegagalan penyimpanan beserta statistik ID pangan.
     *
     * Jumlah ID tidak dikenal dihitung di sini semata untuk bukti empiris
     * "temuan Prototipe 1" pada Bab 5, bukan sebagai validasi alur.
     *
     * @param  array{meals: array<int, mixed>}  $result
     */
    private function logPersistFailure(Throwable $e, array $result, UserProfile $profile): void
    {
        $ids = collect($result['meals'] ?? [])
            ->flatMap(fn (array $meal) => collect($meal['items'] ?? [])->pluck('tkpi_food_id'))
            ->map(fn ($id) => (int) $id)
            ->values();

        $knownCount = TkpiFood::whereIn('id', $ids->unique())->count();

        Log::warning('Chat: penyimpanan menu gagal.', [
            'profile_id' => $profile->id,
            'exception' => $e->getMessage(),
            'tkpi_food_ids' => $ids->all(),
            'total_ids' => $ids->count(),
            'unknown_ids' => $ids->unique()->count() - $knownCount,
        ]);
    }

    private function currentProfile(Request $request): ?UserProfile
    {
        return UserProfile::where('session_token', $request->session()->get('session_token'))->first();
    }

    /**
     * Sesi aktif milik profil. Pada Prototipe 1 satu profil memakai satu sesi;
     * pengelolaan banyak sesi (UC-04) baru dibangun pada fase berikutnya.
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
