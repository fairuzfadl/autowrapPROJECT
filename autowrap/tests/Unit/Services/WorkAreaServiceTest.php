<?php

use App\Enums\Stage;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\Booking;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\WorkAreaService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-406 / S19: WorkAreaService (area kerja) dan Booking::upcomingOpen
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00')); // Senin
    Scenario::businessHours();
    $this->areas = app(WorkAreaService::class);
    $this->pemilik = Scenario::pemilik();
});

/** Pesanan mentah di area $area, mulai $start, pada tahap $stage. */
function bookingInArea(WorkArea $area, string $start, Stage $stage = Stage::Menunggu): Booking
{
    return Scenario::rawBookingAt($start, 60, ['work_area_id' => $area->id], $stage);
}

// create / rename ----------------------------------------------------------------------------------

it('create menambah area aktif yang langsung ikut kapasitas pemesanan', function () {
    Scenario::area('A1');

    $area = $this->areas->create('  A2  ', $this->pemilik);

    expect($area->name)->toBe('A2')
        ->and($area->is_active)->toBeTrue()
        ->and(app(AvailabilityService::class)->freeAreas(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00'))->pluck('name')->all())
        ->toBe(['A1', 'A2']);
});

it('create menolak nama kosong, lebih dari 20 karakter, atau yang sudah dipakai (tanpa membedakan huruf)', function (string $name, string $message) {
    Scenario::area('A1');

    try {
        $this->areas->create($name, $this->pemilik);
        $this->fail('ValidationException tidak dilempar');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('name')->and($e->errors()['name'][0])->toContain($message);
    }

    expect(WorkArea::query()->count())->toBe(1);
})->with([
    'kosong' => ['   ', 'wajib diisi'],
    'terlalu panjang' => [str_repeat('x', 21), 'maksimal 20 karakter'],
    'duplikat' => ['a1', 'sudah dipakai'],
]);

it('rename mengganti nama tanpa memengaruhi pesanan (pesanan menunjuk id)', function () {
    $area = Scenario::area('A3');
    $booking = bookingInArea($area, '2026-12-08 10:00');

    $this->areas->rename($area, 'Bay 3', $this->pemilik);

    expect($area->fresh()->name)->toBe('Bay 3')
        ->and($booking->fresh()->workArea->name)->toBe('Bay 3');
});

it('rename ke nama sendiri diterima, ke nama area lain ditolak', function () {
    $first = Scenario::area('A1');
    Scenario::area('A2');

    expect($this->areas->rename($first, 'A1', $this->pemilik)->name)->toBe('A1')
        ->and(fn () => $this->areas->rename($first, 'A2', $this->pemilik))->toThrow(ValidationException::class);
});

/** Jalankan operasi bernama $operation sebagai $actor (dataset Pest tidak membawa Closure dengan andal). */
function areaOperation(string $operation, WorkAreaService $areas, WorkArea $area, User $actor): mixed
{
    return match ($operation) {
        'create' => $areas->create('A9', $actor),
        'rename' => $areas->rename($area, 'Baru', $actor),
        'setActive' => $areas->setActive($area, false, $actor),
    };
}

it('semua operasi hanya untuk Pemilik', function (string $operation) {
    $area = Scenario::area('A1');
    Scenario::area('A2');

    foreach ([Scenario::kasir(), Scenario::teknisi()] as $actor) {
        expect(fn () => areaOperation($operation, $this->areas, $area, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mengelola area kerja.');
    }

    expect($area->fresh()->name)->toBe('A1')->and($area->fresh()->is_active)->toBeTrue();
})->with(['create', 'rename', 'setActive']);

// setActive ----------------------------------------------------------------------------------------

it('setActive menonaktifkan area tanpa pesanan mendatang, dan area itu keluar dari kapasitas', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');

    $this->areas->setActive($a2, false, $this->pemilik);

    expect($a2->fresh()->is_active)->toBeFalse()
        ->and(app(AvailabilityService::class)->freeAreas(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00'))->pluck('id')->all())
        ->toBe([$a1->id]);

    $this->areas->setActive($a2, true, $this->pemilik);
    expect($a2->fresh()->is_active)->toBeTrue();
});

it('setActive idempoten', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');

    $this->areas->setActive($a2, true, $this->pemilik);
    $this->areas->setActive($a2, false, $this->pemilik);
    $this->areas->setActive($a2, false, $this->pemilik);

    expect($a2->fresh()->is_active)->toBeFalse();
});

it('setActive menolak mematikan area yang masih dipakai pesanan mendatang, menyebut jumlah dan yang terdekat', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $near = bookingInArea($a2, '2026-12-08 10:00', Stage::Menunggu);
    bookingInArea($a2, '2026-12-10 13:00', Stage::Menunggu);
    bookingInArea($a2, '2026-12-09 09:00', Stage::Dikerjakan);

    try {
        $this->areas->setActive($a2, false, $this->pemilik);
        $this->fail('MasterDataRuleViolation tidak dilempar');
    } catch (MasterDataRuleViolation $e) {
        expect($e->getMessage())->toBe(
            'Area A2 masih dipakai 3 pesanan mendatang (terdekat: '.$near->booking_code
            .', Selasa, 8 Des 2026 10.00-11.00). Pindahkan pesanan itu ke area lain lebih dulu.'
        );
    }

    expect($a2->fresh()->is_active)->toBeTrue();
});

it('pesanan Selesai, Diambil, Batal, atau yang sudah lewat hari tidak menghalangi penonaktifan area', function (Stage $stage, string $start) {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    bookingInArea($a2, $start, $stage);

    $this->areas->setActive($a2, false, $this->pemilik);

    expect($a2->fresh()->is_active)->toBeFalse();
})->with([
    'Selesai hari ini' => [Stage::Selesai, '2026-12-07 08:00'],
    'Diambil' => [Stage::Diambil, '2026-12-08 10:00'],
    'Batal' => [Stage::Batal, '2026-12-08 10:00'],
    'Menunggu kemarin' => [Stage::Menunggu, '2026-12-06 15:00'],
]);

it('pesanan hari ini yang sedang dikerjakan sejak pagi menghalangi penonaktifan area', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    bookingInArea($a2, '2026-12-07 08:00', Stage::Dikerjakan);

    expect(fn () => $this->areas->setActive($a2, false, $this->pemilik))->toThrow(MasterDataRuleViolation::class, 'masih dipakai 1 pesanan');
});

it('pesanan di area lain tidak menghalangi penonaktifan area ini', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    bookingInArea($a1, '2026-12-08 10:00');

    $this->areas->setActive($a2, false, $this->pemilik);

    expect($a2->fresh()->is_active)->toBeFalse();
});

it('setActive menolak mematikan area aktif terakhir', function () {
    $only = Scenario::area('A1');
    Scenario::area('A2', active: false);

    expect(fn () => $this->areas->setActive($only, false, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Minimal satu area kerja harus aktif');

    expect($only->fresh()->is_active)->toBeTrue();
});

it('area yang sudah nonaktif boleh diaktifkan walau sempat bermasalah', function () {
    Scenario::area('A1');
    $off = Scenario::area('A2', active: false);

    $this->areas->setActive($off, true, $this->pemilik);

    expect($off->fresh()->is_active)->toBeTrue();
});

it('pesanan yang dibuat setelah area dinonaktifkan tidak memakai area itu', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $this->areas->setActive($a1, false, $this->pemilik);

    $booking = Scenario::booking($service, '2026-12-08 10:00');

    expect($booking->work_area_id)->toBe($a2->id);
});

// list dan pemeriksaan murni -----------------------------------------------------------------------

it('list: urut id, dengan jumlah pesanan mendatang, alasan blokir, dan dua kueri tetap', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    Scenario::area('A3', active: false);
    bookingInArea($a2, '2026-12-08 10:00');
    bookingInArea($a2, '2026-12-09 10:00', Stage::Qc);
    bookingInArea($a1, '2026-12-08 10:00', Stage::Selesai);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $list = $this->areas->list();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(2)
        ->and($list->pluck('name')->all())->toBe(['A1', 'A2', 'A3']);

    $byName = $list->keyBy('name');
    expect($byName['A1']->upcoming_bookings)->toBe(0)
        ->and($byName['A1']->deactivation_block)->toBeNull()
        ->and($byName['A2']->upcoming_bookings)->toBe(2)
        ->and($byName['A2']->deactivation_block)->toContain('Area A2 masih dipakai 2 pesanan mendatang')
        ->and($byName['A3']->deactivation_block)->toBeNull()
        ->and($byName['A1']->isDirty())->toBeFalse();
});

it('deactivationBlock murni dan sama dengan alasan yang dilempar setActive', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    bookingInArea($a2, '2026-12-08 10:00');

    $reason = $this->areas->deactivationBlock($a2);

    expect($reason)->toContain('Area A2 masih dipakai 1 pesanan mendatang')
        ->and(fn () => $this->areas->setActive($a2, false, $this->pemilik))->toThrow(MasterDataRuleViolation::class, $reason)
        ->and($a2->fresh()->is_active)->toBeTrue();
});

it('area yang dinonaktifkan setelah pesanannya dipindahkan tetap konsisten dengan BookingService::moveArea', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $kasir = Scenario::kasir();
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    expect($booking->work_area_id)->toBe($a1->id);

    expect(fn () => $this->areas->setActive($a1, false, $this->pemilik))->toThrow(MasterDataRuleViolation::class);

    app(BookingService::class)->moveArea($booking, $a2->id, $kasir);
    $this->areas->setActive($a1, false, $this->pemilik);

    expect($a1->fresh()->is_active)->toBeFalse()
        ->and($booking->fresh()->work_area_id)->toBe($a2->id);
});

// Booking::upcomingOpen ----------------------------------------------------------------------------

it('upcomingOpen: hanya Menunggu, Dikerjakan, QC yang mulai hari ini 00:00 atau sesudahnya', function () {
    $area = Scenario::area('A1');
    $expected = [
        bookingInArea($area, '2026-12-07 08:00', Stage::Menunggu)->id,
        bookingInArea($area, '2026-12-08 08:00', Stage::Dikerjakan)->id,
        bookingInArea($area, '2026-12-30 08:00', Stage::Qc)->id,
    ];
    bookingInArea($area, '2026-12-06 23:30', Stage::Menunggu);   // kemarin
    bookingInArea($area, '2026-12-08 10:00', Stage::Selesai);
    bookingInArea($area, '2026-12-08 11:00', Stage::Diambil);
    bookingInArea($area, '2026-12-08 12:00', Stage::Batal);

    expect(Booking::query()->upcomingOpen()->orderBy('id')->pluck('id')->all())->toBe($expected);
});

it('upcomingOpen membaca hari ini menurut Asia/Jakarta, bukan UTC', function () {
    $area = Scenario::area('A1');
    // 06 Des 2026 18:30 UTC = 07 Des 2026 01:30 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-12-06 18:30:00', 'UTC'));
    $today = bookingInArea($area, '2026-12-07 08:00');
    bookingInArea($area, '2026-12-06 20:00');

    expect(Booking::query()->upcomingOpen()->pluck('id')->all())->toBe([$today->id]);
});
