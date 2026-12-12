<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi masukan profil antropometri sesuai Tabel 4.6 Bab 4.
 * Batas bawah dan atas ditulis persis seperti dokumen agar selaras saat
 * pengujian black-box di Bab 5.
 */
class StoreProfileRequest extends FormRequest
{
    /**
     * Tidak memakai otorisasi berbasis user; sistem tanpa autentikasi.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Usia dewasa AKG Kemenkes RI: 19 sampai 64 tahun inklusif.
            'age' => ['required', 'integer', 'min:19', 'max:64'],
            'gender' => ['required', 'in:male,female'],
            // Batas 30,0-250,0 kg dan 100,0-250,0 cm, dua desimal.
            'weight_kg' => ['required', 'numeric', 'between:30,250'],
            'height_cm' => ['required', 'numeric', 'between:100,250'],
            // Tiga tingkat aktivitas yang dikenali TdeeService.
            'activity_level' => ['required', 'in:light,moderate,heavy'],
        ];
    }

    /**
     * Pesan galat berbahasa Indonesia agar bisa langsung ditampilkan di form.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'age.required' => 'Usia wajib diisi.',
            'age.integer' => 'Usia harus berupa angka bulat.',
            'age.min' => 'Usia minimal 19 tahun.',
            'age.max' => 'Usia maksimal 64 tahun.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'gender.in' => 'Jenis kelamin harus pria atau wanita.',
            'weight_kg.required' => 'Berat badan wajib diisi.',
            'weight_kg.numeric' => 'Berat badan harus berupa angka.',
            'weight_kg.between' => 'Berat badan harus antara 30 dan 250 kg.',
            'height_cm.required' => 'Tinggi badan wajib diisi.',
            'height_cm.numeric' => 'Tinggi badan harus berupa angka.',
            'height_cm.between' => 'Tinggi badan harus antara 100 dan 250 cm.',
            'activity_level.required' => 'Tingkat aktivitas wajib dipilih.',
            'activity_level.in' => 'Tingkat aktivitas tidak dikenali.',
        ];
    }
}
