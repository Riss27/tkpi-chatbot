<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProfileRequest;
use App\Models\UserProfile;
use App\Services\TdeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menangani UC-01: pengisian profil, perhitungan energi, dan penyimpanannya.
 */
class ProfileController extends Controller
{
    public function __construct(private readonly TdeeService $tdeeService) {}

    /**
     * Tampilkan formulir profil beserta hasil hitung terakhir (bila ada).
     */
    public function show(Request $request): Response
    {
        $profile = $this->currentProfile($request);

        return Inertia::render('ProfilePage', [
            'profile' => $profile ? [
                'age' => $profile->age,
                'gender' => $profile->gender,
                'weight_kg' => (float) $profile->weight_kg,
                'height_cm' => (float) $profile->height_cm,
                'activity_level' => $profile->activity_level,
                'pal_factor' => (float) $profile->pal_factor,
                'bmr_kcal' => (float) $profile->bmr_kcal,
                'tdee_kcal' => (float) $profile->tdee_kcal,
                'updated_at' => $profile->updated_at?->toIso8601String(),
            ] : null,
        ]);
    }

    /**
     * Hitung BMR/TDEE di backend lalu simpan profil.
     *
     * Satu session_token hanya punya satu profil, sehingga data lama
     * diperbarui, bukan digandakan (UC-01 skenario alternatif 4).
     */
    public function store(StoreProfileRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->tdeeService->calculate(
            age: (int) $data['age'],
            gender: $data['gender'],
            weightKg: (float) $data['weight_kg'],
            heightCm: (float) $data['height_cm'],
            activityLevel: $data['activity_level'],
        );

        UserProfile::updateOrCreate(
            ['session_token' => $request->session()->get('session_token')],
            [
                'age' => $data['age'],
                'gender' => $data['gender'],
                'weight_kg' => $data['weight_kg'],
                'height_cm' => $data['height_cm'],
                'activity_level' => $data['activity_level'],
                'pal_factor' => $result['pal_factor'],
                'bmr_kcal' => $result['bmr_kcal'],
                'tdee_kcal' => $result['tdee_kcal'],
            ],
        );

        return redirect()
            ->route('profile.show')
            ->with('success', 'Profil tersimpan. Target energi harian Anda '
                .number_format($result['tdee_kcal'], 2, ',', '.').' kkal.');
    }

    /**
     * Profil milik token sesi yang sedang aktif, atau null bila belum diisi.
     */
    private function currentProfile(Request $request): ?UserProfile
    {
        return UserProfile::where('session_token', $request->session()->get('session_token'))->first();
    }
}
