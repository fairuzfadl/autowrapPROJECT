<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Semua tes (Unit dan Feature) memakai TestCase Laravel dan MySQL asli
| (autowrap317_test, lihat phpunit.xml). RefreshDatabase menjalankan migrate:fresh sekali,
| lalu membungkus tiap tes dalam transaksi. Basis data sengaja bukan SQLite agar
| UNIQUE, FK, dan kolom tergenerasi MySQL teruji sungguhan.
|
*/

uses(TestCase::class, RefreshDatabase::class)->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

if (! function_exists('jakarta')) {
    /**
     * Waktu dalam zona Asia/Jakarta, mis. jakarta('2026-12-01 10:05').
     */
    function jakarta(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'Asia/Jakarta');
    }
}
