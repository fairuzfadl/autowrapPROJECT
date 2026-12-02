<?php

use App\Enums\CarSize;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Holiday;
use App\Models\Service;
use App\Models\WorkArea;
use App\Services\AvailabilityService;
use App\Support\BusinessSettings;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));

    app(BusinessSettings::class)->set('open_time', '08:00');
    app(BusinessSettings::class)->set('close_time', '21:00');
    app(BusinessSettings::class)->set('max_advance_days', '30');
    app(BusinessSettings::class)->set('closed_weekdays', '');
});

it('mengembalikan daftar jam kosong dengan batas jam tutup (TC-02, FR-02.3)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 120, 'is_active' => true]);

    $slots = app(AvailabilityService::class)->getAvailableSlots($service, CarSize::Sedang, '2026-12-08');
    $times = array_column($slots, 'time');

    expect($times[0])->toBe('08:00')
        ->and(end($times))->toBe('19:00')
        ->and($times)->not->toContain('19:30')
        ->and($times)->not->toContain('20:00');
});

it('menandai jam lewat pada hari ini sebagai Penuh dan is_past true', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 60, 'is_active' => true]);

    // Sekarang 09:00 -> 08:00, 08:30, 09:00 sudah lewat; 09:30 kosong.
    $slots = collect(app(AvailabilityService::class)->getAvailableSlots($service, CarSize::Kecil, '2026-12-07'))
        ->keyBy('time');

    expect($slots['08:00']['available'])->toBeFalse()
        ->and($slots['08:00']['is_past'])->toBeTrue()
        ->and($slots['09:00']['available'])->toBeFalse()
        ->and($slots['09:00']['is_past'])->toBeTrue()
        ->and($slots['09:30']['available'])->toBeTrue()
        ->and($slots['09:30']['is_past'])->toBeFalse();
});

it('mengembalikan larik kosong untuk hari libur, hari tutup mingguan, masa lalu, dan lebih dari 30 hari (TC-03)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 60, 'is_active' => true]);
    $availability = app(AvailabilityService::class);

    Holiday::query()->create(['date' => '2026-12-10', 'note' => 'Libur bengkel']);
    app(BusinessSettings::class)->set('closed_weekdays', [0]); // Minggu = 0 (2026-12-13)

    expect($availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-06'))->toBe([])
        ->and($availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-10'))->toBe([])
        ->and($availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-13'))->toBe([])
        ->and($availability->getAvailableSlots($service, CarSize::Sedang, '2027-01-07'))->toBe([]); // +31 hari
});

it('menandai jam sebagai Penuh ketika seluruh area kerja aktif terisi (FR-02.2)', function () {
    $a1 = WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $a2 = WorkArea::factory()->create(['name' => 'A2', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 60, 'is_active' => true]);

    $b1 = Booking::factory()->create(['work_area_id' => $a1->id, 'service_id' => $service->id]);
    $b2 = Booking::factory()->create(['work_area_id' => $a2->id, 'service_id' => $service->id]);

    // Isi jam 10:00 dan 10:30 di kedua area
    foreach ([$a1->id => $b1->id, $a2->id => $b2->id] as $areaId => $bookingId) {
        BookingSlot::query()->create(['booking_id' => $bookingId, 'work_area_id' => $areaId, 'slot_start' => '2026-12-08 10:00:00']);
        BookingSlot::query()->create(['booking_id' => $bookingId, 'work_area_id' => $areaId, 'slot_start' => '2026-12-08 10:30:00']);
    }

    $slots = collect(app(AvailabilityService::class)->getAvailableSlots($service, CarSize::Sedang, '2026-12-08'))
        ->keyBy('time');

    // Layanan 60 menit: mulai 09:30 butuh [09:30, 10:00] -> bentrok di 10:00 -> Penuh
    expect($slots['09:00']['status'])->toBe('kosong')
        ->and($slots['09:30']['status'])->toBe('Penuh')
        ->and($slots['10:00']['status'])->toBe('Penuh')
        ->and($slots['10:30']['status'])->toBe('Penuh')
        ->and($slots['11:00']['status'])->toBe('kosong');
});

it('memilih area kerja kosong pertama secara first-fit (T-102)', function () {
    $a1 = WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $a2 = WorkArea::factory()->create(['name' => 'A2', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 60, 'is_active' => true]);
    $booking = Booking::factory()->create(['work_area_id' => $a1->id, 'service_id' => $service->id]);

    BookingSlot::query()->create([
        'booking_id' => $booking->id,
        'work_area_id' => $a1->id,
        'slot_start' => '2026-12-08 10:00:00',
    ]);

    $availability = app(AvailabilityService::class);

    // 10:00-11:00: A1 terisi, harus pilih A2
    $free = $availability->findFreeArea(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00'));
    expect($free?->id)->toBe($a2->id);

    // Bila exclude booking milik A1, A1 kembali terpilih pertama
    $freeExcluded = $availability->findFreeArea(jakarta('2026-12-08 10:00'), jakarta('2026-12-08 11:00'), $booking->id);
    expect($freeExcluded?->id)->toBe($a1->id);
});

it('mengembalikan 3 jam kosong terdekat dari waktu yang diminta (T-102, FR-03.2)', function () {
    $a1 = WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['duration_minutes' => 60, 'is_active' => true]);
    $booking = Booking::factory()->create(['work_area_id' => $a1->id, 'service_id' => $service->id]);

    BookingSlot::query()->create(['booking_id' => $booking->id, 'work_area_id' => $a1->id, 'slot_start' => '2026-12-08 10:00:00']);
    BookingSlot::query()->create(['booking_id' => $booking->id, 'work_area_id' => $a1->id, 'slot_start' => '2026-12-08 10:30:00']);

    $nearest = app(AvailabilityService::class)->nearestSlots($service, CarSize::Sedang, '2026-12-08 10:00', 3);
    $times = array_column($nearest, 'time');

    expect($times)->toHaveCount(3)
        ->and($times)->toBe(['09:00', '11:00', '08:30']);
});
