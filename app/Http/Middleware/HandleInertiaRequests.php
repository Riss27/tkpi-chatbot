<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $profile = \App\Models\UserProfile::where(
            'session_token', $request->session()->get('session_token'),
        )->first();

        return [
            ...parent::share($request),
            // Pesan sekali tampil setelah redirect (berhasil/gagal).
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            // Profil ringkas untuk sidebar. Nilai energi hanya untuk tampilan,
            // perhitungan tetap dilakukan ulang di backend saat dibutuhkan.
            'activeProfile' => fn () => $profile ? [
                'id' => $profile->id,
                'age' => $profile->age,
                'gender' => $profile->gender,
                'weight_kg' => (float) $profile->weight_kg,
                'height_cm' => (float) $profile->height_cm,
                'activity_level' => $profile->activity_level,
                'bmr_kcal' => (float) $profile->bmr_kcal,
                'tdee_kcal' => (float) $profile->tdee_kcal,
            ] : null,
        ];
    }
}
