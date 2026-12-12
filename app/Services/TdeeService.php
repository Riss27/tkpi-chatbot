<?php

namespace App\Services;

/**
 * Perhitungan BMR dan TDEE yang sepenuhnya deterministik.
 *
 * Semua angka target energi di sistem berasal dari kelas ini, bukan dari LLM.
 * Tidak ada akses basis data maupun state, sehingga mudah diuji satuan.
 */
class TdeeService
{
    /**
     * Faktor Tingkat Aktivitas Fisik (PAL) sesuai Tabel 4.4 Bab 4.
     * Nilai PAL ditulis di satu tempat saja agar tidak ada salinan yang
     * bisa berbeda antar komponen.
     */
    private const PAL_FACTORS = [
        'light' => 1.55,
        'moderate' => 1.85,
        'heavy' => 2.20,
    ];

    /**
     * Hitung BMR (Mifflin-St Jeor) dan TDEE.
     *
     * @param  int  $age  Usia dalam tahun (19-64, sudah divalidasi FormRequest).
     * @param  string  $gender  'male' atau 'female'.
     * @param  float  $weightKg  Berat badan dalam kilogram.
     * @param  float  $heightCm  Tinggi badan dalam sentimeter.
     * @param  string  $activityLevel  'light', 'moderate', atau 'heavy'.
     * @return array{pal_factor: float, bmr_kcal: float, tdee_kcal: float}
     */
    public function calculate(
        int $age,
        string $gender,
        float $weightKg,
        float $heightCm,
        string $activityLevel,
    ): array {
        $palFactor = self::PAL_FACTORS[$activityLevel];

        // Mifflin-St Jeor: konstanta dibedakan hanya oleh jenis kelamin.
        // Pria +5, wanita -161 (rumus 4.1 dan 4.2 Bab 4).
        $bmr = (10 * $weightKg) + (6.25 * $heightCm) - (5 * $age)
            + ($gender === 'male' ? 5 : -161);

        // TDEE = BMR x PAL (rumus 4.3 Bab 4). Tanpa defisit/surplus.
        $tdee = $bmr * $palFactor;

        return [
            'pal_factor' => $palFactor,
            // Dibulatkan dua desimal agar nilai yang disimpan ke DECIMAL(8,2)
            // sama persis dengan yang ditampilkan ke pengguna.
            'bmr_kcal' => round($bmr, 2),
            'tdee_kcal' => round($tdee, 2),
        ];
    }
}
