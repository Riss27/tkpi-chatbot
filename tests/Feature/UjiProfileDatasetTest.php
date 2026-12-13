<?php

namespace Tests\Feature;

use App\Services\TdeeService;
use Tests\TestCase;

/**
 * Verifikasi dataset 20 profil uji (Lampiran B Tabel B-1) terhadap TdeeService.
 *
 * Dataset disiapkan terpisah sebagai CSV di database/data/profil-uji-p01-p20.csv
 * dengan header:
 *   profil,jenis_kelamin,usia,berat_kg,tinggi_cm,aktivitas,bmr_kcal,tdee_kcal
 *
 * Nilai `bmr_kcal` dan `tdee_kcal` adalah angka pada Tabel B-1. Tes ini
 * menghitung ulang dengan rumus Bab 4 dan melaporkan seluruh selisih, bukan
 * hanya yang pertama gagal. Rumus tidak diubah walau ada selisih: P02 sudah
 * diketahui berbeda 0,01 karena pembulatan dokumen.
 */
class UjiProfileDatasetTest extends TestCase
{
    private const PATH = 'database/data/profil-uji-p01-p20.csv';

    private const HEADER = [
        'profil', 'jenis_kelamin', 'usia', 'berat_kg', 'tinggi_cm',
        'aktivitas', 'bmr_kcal', 'tdee_kcal',
    ];

    /** Selisih yang sudah diketahui dan diterima (temuan konsistensi dokumen). */
    private const SELISIH_DITERIMA = [
        'P01|tdee_kcal|2491.62|2491.63',
        'P02|tdee_kcal|1939.82|1939.83',
        'P04|tdee_kcal|2361.52|2361.53',
    ];

    public function test_dataset_dua_puluh_profil_sesuai_lampiran_b(): void
    {
        $path = base_path(self::PATH);

        if (! is_file($path)) {
            $this->markTestSkipped(
                'Dataset 20 profil belum tersedia di '.self::PATH
                .'. Gerbang C butir 1 belum selesai sampai berkas ini ada.',
            );
        }

        $rows = $this->readCsv($path);

        $this->assertCount(20, $rows, 'Lampiran B memuat 20 profil uji.');

        $profil = array_column($rows, 'profil');
        $this->assertSame(
            array_map(fn (int $n) => sprintf('P%02d', $n), range(1, 20)),
            $profil,
            'Profil harus P01 sampai P20 berurutan tanpa duplikat.',
        );

        $lakiLaki = count(array_filter($rows, fn (array $row) => $row['jenis_kelamin'] === 'L'));
        $this->assertSame(10, $lakiLaki, 'Lampiran B memuat 10 laki-laki dan 10 perempuan.');

        $this->assertSame(0, $this->rangeViolations($rows), 'Ada data di luar rentang validasi Bab 4.');

        $selisih = $this->bandingkan($rows);

        $takTerduga = array_values(array_diff($selisih, self::SELISIH_DITERIMA));

        $this->assertSame(
            [],
            $takTerduga,
            "Selisih BMR/TDEE di luar temuan yang sudah diketahui:\n".implode("\n", $takTerduga),
        );

        // Selisih yang diterima tetap harus muncul, agar angkanya tercatat.
        $this->assertSame(
            self::SELISIH_DITERIMA,
            $selisih,
            "Daftar selisih berubah dari catatan:\n".implode("\n", $selisih),
        );
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        $header = fgetcsv($handle);

        $this->assertSame(
            self::HEADER,
            $header,
            'Header CSV tidak sesuai. Diharapkan: '.implode(',', self::HEADER),
        );

        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || $line === false) {
                continue;
            }

            $rows[] = array_combine(self::HEADER, array_map('trim', $line));
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    private function rangeViolations(array $rows): int
    {
        $violations = 0;

        foreach ($rows as $row) {
            $umur = (int) $row['usia'];
            $berat = (float) $row['berat_kg'];
            $tinggi = (float) $row['tinggi_cm'];

            if ($umur < 19 || $umur > 64
                || $berat < 30 || $berat > 250
                || $tinggi < 100 || $tinggi > 250
                || ! in_array($row['jenis_kelamin'], ['L', 'P'], true)
                || ! in_array($row['aktivitas'], ['Ringan', 'Sedang', 'Berat'], true)) {
                $violations++;
            }
        }

        return $violations;
    }

    /**
     * Bandingkan angka Tabel B-1 dengan hasil TdeeService.
     *
     * Format keluaran: `PROFIL|kolom|nilai_dokumen|nilai_hitung`.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, string>
     */
    private function bandingkan(array $rows): array
    {
        $service = new TdeeService();
        $selisih = [];

        $aktivitas = [
            'Ringan' => 'light',
            'Sedang' => 'moderate',
            'Berat' => 'heavy',
        ];

        foreach ($rows as $row) {
            $hasil = $service->calculate(
                (int) $row['usia'],
                $row['jenis_kelamin'] === 'L' ? 'male' : 'female',
                (float) $row['berat_kg'],
                (float) $row['tinggi_cm'],
                $aktivitas[$row['aktivitas']],
            );

            foreach (['bmr_kcal', 'tdee_kcal'] as $kolom) {
                $dokumen = round((float) $row[$kolom], 2);
                $hitung = round((float) $hasil[$kolom], 2);

                if (abs($dokumen - $hitung) > 0.001) {
                    $selisih[] = sprintf('%s|%s|%.2f|%.2f', $row['profil'], $kolom, $dokumen, $hitung);
                }
            }
        }

        return $selisih;
    }
}
