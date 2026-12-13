<?php

namespace Tests;

use App\Models\TkpiFood;
use App\Services\RagService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Collection;

abstract class TestCase extends BaseTestCase
{
    /**
     * Kunci kandidat RAG pada sekumpulan ID tertentu.
     *
     * RagService asli memakai ORDER BY RAND(), sehingga kandidat yang
     * ditawarkan ke model berubah setiap permintaan. Pengujian validasi perlu
     * daftar kandidat yang pasti agar dapat membedakan "ID sah" dan "ID di
     * luar kandidat" tanpa menebak.
     *
     * @param  array<int, int>  $ids
     */
    protected function fakeCandidates(array $ids): void
    {
        $this->app->instance(RagService::class, new class($ids) extends RagService
        {
            /**
             * @param  array<int, int>  $candidateIds
             */
            public function __construct(private readonly array $candidateIds) {}

            public function retrieve(float $tdeeKcal): Collection
            {
                return TkpiFood::query()
                    ->whereIn('id', $this->candidateIds)
                    ->orderBy('id')
                    ->get();
            }
        });
    }
}
