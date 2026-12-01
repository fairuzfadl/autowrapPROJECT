<?php

use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\WorkArea;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('UNIQUE (work_area_id, slot_start) menolak slot ganda di area dan jam yang sama', function () {
    $area = WorkArea::factory()->create();
    $first = Booking::factory()->create(['work_area_id' => $area->id]);
    $second = Booking::factory()->create(['work_area_id' => $area->id]);

    BookingSlot::create([
        'booking_id' => $first->id,
        'work_area_id' => $area->id,
        'slot_start' => '2026-12-02 10:00:00',
    ]);

    expect(fn () => BookingSlot::create([
        'booking_id' => $second->id,
        'work_area_id' => $area->id,
        'slot_start' => '2026-12-02 10:00:00',
    ]))->toThrow(QueryException::class);

    expect(BookingSlot::where('work_area_id', $area->id)->count())->toBe(1);
});

it('pesan kedua gagal juga bila dimasukkan lewat query builder mentah', function () {
    $area = WorkArea::factory()->create();
    $first = Booking::factory()->create(['work_area_id' => $area->id]);
    $second = Booking::factory()->create(['work_area_id' => $area->id]);

    $row = fn (int $bookingId) => [
        'booking_id' => $bookingId,
        'work_area_id' => $area->id,
        'slot_start' => '2026-12-02 10:30:00',
    ];

    DB::table('booking_slots')->insert($row($first->id));

    expect(fn () => DB::table('booking_slots')->insert($row($second->id)))
        ->toThrow(QueryException::class);
});

it('mengizinkan jam yang sama di area kerja berbeda', function () {
    [$a1, $a2] = WorkArea::factory()->count(2)->create();
    $first = Booking::factory()->create(['work_area_id' => $a1->id]);
    $second = Booking::factory()->create(['work_area_id' => $a2->id]);

    BookingSlot::create(['booking_id' => $first->id, 'work_area_id' => $a1->id, 'slot_start' => '2026-12-02 10:00:00']);
    BookingSlot::create(['booking_id' => $second->id, 'work_area_id' => $a2->id, 'slot_start' => '2026-12-02 10:00:00']);

    expect(BookingSlot::count())->toBe(2);
});

it('mengizinkan jam berbeda di area yang sama', function () {
    $area = WorkArea::factory()->create();
    $booking = Booking::factory()->create(['work_area_id' => $area->id]);

    foreach (['10:00:00', '10:30:00', '11:00:00'] as $time) {
        BookingSlot::create(['booking_id' => $booking->id, 'work_area_id' => $area->id, 'slot_start' => "2026-12-02 {$time}"]);
    }

    expect($booking->slots()->count())->toBe(3);
});

it('slot yang ditolak tidak mengubah slot pemilik asli', function () {
    $area = WorkArea::factory()->create();
    $owner = Booking::factory()->create(['work_area_id' => $area->id]);
    $other = Booking::factory()->create(['work_area_id' => $area->id]);

    BookingSlot::create(['booking_id' => $owner->id, 'work_area_id' => $area->id, 'slot_start' => '2026-12-02 12:00:00']);

    try {
        BookingSlot::create(['booking_id' => $other->id, 'work_area_id' => $area->id, 'slot_start' => '2026-12-02 12:00:00']);
    } catch (QueryException) {
        // diharapkan
    }

    expect(BookingSlot::where('work_area_id', $area->id)->value('booking_id'))->toBe($owner->id);
});

it('slot ikut terhapus saat pesanan dihapus (ON DELETE CASCADE)', function () {
    $area = WorkArea::factory()->create();
    $booking = Booking::factory()->create(['work_area_id' => $area->id]);

    foreach (['10:00:00', '10:30:00'] as $time) {
        BookingSlot::create(['booking_id' => $booking->id, 'work_area_id' => $area->id, 'slot_start' => "2026-12-02 {$time}"]);
    }
    expect(BookingSlot::count())->toBe(2);

    $booking->delete();

    expect(BookingSlot::count())->toBe(0);
});

it('slot yang dibebaskan dapat dipakai pesanan lain', function () {
    $area = WorkArea::factory()->create();
    $first = Booking::factory()->create(['work_area_id' => $area->id]);
    $second = Booking::factory()->create(['work_area_id' => $area->id]);

    BookingSlot::create(['booking_id' => $first->id, 'work_area_id' => $area->id, 'slot_start' => '2026-12-02 14:00:00']);
    $first->delete();

    BookingSlot::create(['booking_id' => $second->id, 'work_area_id' => $area->id, 'slot_start' => '2026-12-02 14:00:00']);

    expect(BookingSlot::where('work_area_id', $area->id)->count())->toBe(1);
});
