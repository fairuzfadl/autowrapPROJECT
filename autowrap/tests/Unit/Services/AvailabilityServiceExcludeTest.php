<?php

use App\Enums\CarSize;
use App\Services\AvailabilityService;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    Scenario::businessHours();
    $this->availability = app(AvailabilityService::class);
});

it('freeAreas mengembalikan semua area aktif yang kosong urut ID dan melewatkan area nonaktif', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $a3 = Scenario::area('A3');
    Scenario::area('A4', active: false);
    $service = Scenario::service(60);

    $booking = Scenario::booking($service, '2026-12-08 10:00'); // first-fit: A1

    $free = $this->availability->freeAreas(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00'));

    expect($booking->work_area_id)->toBe($a1->id)
        ->and($free->pluck('id')->all())->toBe([$a2->id, $a3->id]);
});

it('freeAreas mengecualikan slot milik pesanan tertentu dan konsisten dengan findFreeArea', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // A1

    $start = jakarta('2026-12-08 10:00');
    $end = jakarta('2026-12-08 11:00');

    expect($this->availability->freeAreas($start, $end)->pluck('id')->all())->toBe([$a2->id])
        ->and($this->availability->freeAreas($start, $end, $booking->id)->pluck('id')->all())->toBe([$a1->id, $a2->id])
        ->and($this->availability->findFreeArea($start, $end)?->id)->toBe($a2->id)
        ->and($this->availability->findFreeArea($start, $end, $booking->id)?->id)->toBe($a1->id);
});

it('freeAreas kosong untuk rentang tidak valid atau tanpa area aktif', function () {
    expect($this->availability->freeAreas(jakarta('2026-12-08 11:00'), jakarta('2026-12-08 10:00')))->toHaveCount(0)
        ->and($this->availability->freeAreas(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00')))->toHaveCount(0);
});

it('getAvailableSlots dan nearestSlots tidak menghitung slot milik pesanan yang dikecualikan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // slot 10:00 dan 10:30

    $withoutExclude = collect($this->availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-08'))->keyBy('time');
    $withExclude = collect($this->availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-08', $booking->id))->keyBy('time');

    // Layanan 60 menit: mulai 09:30, 10:00, 10:30 bentrok dengan pesanan itu; dengan pengecualian kembali kosong.
    expect($withoutExclude['10:00']['available'])->toBeFalse()
        ->and($withoutExclude['10:30']['available'])->toBeFalse()
        ->and($withExclude['10:00']['available'])->toBeTrue()
        ->and($withExclude['10:30']['available'])->toBeTrue()
        ->and($withExclude['09:30']['available'])->toBeTrue();

    $nearest = $this->availability->nearestSlots($service, CarSize::Sedang, '2026-12-08 10:00', 3, $booking->id);
    expect(array_column($nearest, 'time'))->toBe(['10:00', '09:30', '10:30']);
});

it('perilaku S1 tanpa pengecualian tidak berubah (parameter baru opsional)', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    Scenario::booking($service, '2026-12-08 10:00');

    $nearest = $this->availability->nearestSlots($service, CarSize::Sedang, '2026-12-08 10:00', 3);

    expect(array_column($nearest, 'time'))->toBe(['09:00', '11:00', '08:30']);
});
