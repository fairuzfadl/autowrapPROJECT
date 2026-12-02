<?php

use App\Enums\Stage;
use App\Exceptions\SlotTakenException;
use App\Models\BookingSlot;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\QueueService;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Integrasi jadwal sprint S2 (T-205, T-206, TC-15)
|--------------------------------------------------------------------------
|
| Walk-in, ubah jam, pindah area, dan pembatalan bekerja pada kapasitas yang sama dengan pemesanan
| online. Tes ini menjalankan urutan kerja Kasir pada dua area kerja dan memastikan kapasitas
| tidak pernah tumpang tindih (UNIQUE area + slot) dan slot selalu sesuai pesanan aktif.
|
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:10:00')); // Senin
    Scenario::businessHours();
    $this->bookings = app(BookingService::class);
    $this->availability = app(AvailabilityService::class);
    $this->kasir = Scenario::kasir();
});

it('alur Kasir pada dua area: walk-in penuh menawarkan 3 jam, ubah jam berpindah area, batal membuka jam, pindah area; kapasitas selalu konsisten', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);

    $walkIn = fn (string $plate, string $whatsapp, array $extra = []): array => [
        'service_id' => $service->id,
        'car_size' => 'sedang',
        'plate_number' => $plate,
        'whatsapp' => $whatsapp,
        ...$extra,
    ];

    // 1) Pelanggan online memesan 10:00 hari ini; area pertama (A1) dipakai.
    $online = Scenario::booking($service, '2026-12-07 10:00');
    expect($online->work_area_id)->toBe($a1->id);

    // 2) Walk-in pertama jam 09:30 butuh 09:30 dan 10:00: A1 bentrok di 10:00, jadi A2.
    $w1 = $this->bookings->createWalkIn($walkIn('D 1 AA', '081200000001'), $this->kasir);
    expect($w1->start_at->format('H:i'))->toBe('09:30')
        ->and($w1->work_area_id)->toBe($a2->id);

    // 3) TC-15: walk-in kedua jam 09:30 penuh di kedua area; muncul tepat 3 jam terdekat hari ini.
    try {
        $this->bookings->createWalkIn($walkIn('D 2 BB', '081200000002'), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect(array_column($e->nearestSlots, 'time'))->toBe(['10:30', '11:00', '11:30']);
    }

    // 4) Kasir memilih 11:00 dari saran: area pertama yang kosong (A1) dipakai.
    $w2 = $this->bookings->createWalkIn($walkIn('D 2 BB', '081200000002', ['time' => '11:00']), $this->kasir);
    expect($w2->start_at->format('H:i'))->toBe('11:00')
        ->and($w2->work_area_id)->toBe($a1->id);

    // 5) Pesanan online diundur ke 11:30: A1 terisi walk-in kedua, jadi pindah ke A2 yang kosong.
    $this->bookings->reschedule($online, jakarta('2026-12-07 11:30'), $this->kasir);
    expect($online->start_at->format('H:i'))->toBe('11:30')
        ->and($online->work_area_id)->toBe($a2->id);

    // 6) Walk-in pertama dibatalkan: A2 09:30-10:30 kosong lagi dan slotnya hilang.
    $this->bookings->cancel($w1, 'Pelanggan memilih bengkel lain', $this->kasir);
    expect($w1->stage)->toBe(Stage::Batal)
        ->and(BookingSlot::query()->where('booking_id', $w1->id)->count())->toBe(0);

    // 7) Walk-in ketiga jam 09:30 menempati A1 (area pertama yang kosong), lalu dipindah ke A2.
    $w3 = $this->bookings->createWalkIn($walkIn('D 3 CC', '081200000003'), $this->kasir);
    expect($w3->start_at->format('H:i'))->toBe('09:30')
        ->and($w3->work_area_id)->toBe($a1->id);

    $this->bookings->moveArea($w3, $a2->id, $this->kasir);
    expect($w3->work_area_id)->toBe($a2->id)
        ->and($this->availability->freeAreas(jakarta('2026-12-07 09:30'), jakarta('2026-12-07 10:30'))->pluck('id')->all())
        ->toBe([$a1->id]);

    // Kapasitas: tidak ada slot ganda; slot hanya milik pesanan aktif dan sesuai durasi, area, serta jamnya.
    $duplicates = BookingSlot::query()
        ->select('work_area_id', 'slot_start')
        ->groupBy('work_area_id', 'slot_start')
        ->havingRaw('COUNT(*) > 1')
        ->get();

    expect($duplicates)->toHaveCount(0)
        ->and(BookingSlot::query()->count())->toBe(6);

    foreach ([$online, $w2, $w3] as $booking) {
        $slots = BookingSlot::query()->where('booking_id', $booking->id)->orderBy('slot_start')->get();

        expect($slots)->toHaveCount(2)
            ->and($slots->pluck('work_area_id')->unique()->values()->all())->toBe([$booking->fresh()->work_area_id])
            ->and($slots->first()->slot_start->format('H:i'))->toBe($booking->fresh()->start_at->format('H:i'));
    }

    // Papan hari ini hanya memuat pesanan aktif, urut jam mulai (lalu area).
    $queue = app(QueueService::class);
    expect($queue->todayBoard()->pluck('id')->all())->toBe([$w3->id, $w2->id, $online->id])
        ->and($queue->stageCounts())->toMatchArray(['menunggu' => 3, 'total' => 3]);
});

it('walk-in, ubah jam, dan pemesanan online berebut jam yang sama: tiap jam tepat satu pemenang dan tidak ada slot ganda', function () {
    $area = Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    // Ubah jam menempati 14:00; pemesanan online di 14:00 kalah.
    $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $this->kasir);
    expect(fn () => Scenario::booking($service, '2026-12-08 14:00'))->toThrow(SlotTakenException::class);

    // Jam 10:00 yang dilepas diambil pemesan online lain; ubah jam ke 10:00 kini bentrok.
    $other = Scenario::booking($service, '2026-12-08 10:00');
    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-08 10:00'), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->nearestSlots)->not->toBeEmpty()
            ->and(array_column($e->nearestSlots, 'time'))->not->toContain('10:00');
    }

    // Pembatalan pesanan lain membuka 10:00; ubah jam yang sama kini berhasil.
    $this->bookings->cancel($other, 'Salah input', $this->kasir);
    $this->bookings->reschedule($booking, jakarta('2026-12-08 10:00'), $this->kasir);

    expect($booking->fresh()->start_at->format('H:i'))->toBe('10:00')
        ->and($booking->fresh()->work_area_id)->toBe($area->id)
        ->and(BookingSlot::query()->count())->toBe(2);
});
