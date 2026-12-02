<?php

use App\Enums\CarSize;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Holiday;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\QueueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:10:00')); // Senin; pesanan uji berada di Selasa 2026-12-08
    Scenario::businessHours();
    $this->bookings = app(BookingService::class);
    $this->kasir = Scenario::kasir();
});

/**
 * Jam mulai (H:i) seluruh slot milik pesanan, urut waktu.
 *
 * @return list<string>
 */
function scheduleSlotTimes(Booking $booking): array
{
    return BookingSlot::query()
        ->where('booking_id', $booking->id)
        ->orderBy('slot_start')
        ->get()
        ->map(fn (BookingSlot $slot): string => $slot->slot_start->format('H:i'))
        ->all();
}

/**
 * ID area kerja yang ditempati slot pesanan (tanpa duplikat).
 *
 * @return list<int>
 */
function scheduleSlotAreaIds(Booking $booking): array
{
    return BookingSlot::query()
        ->where('booking_id', $booking->id)
        ->distinct()
        ->pluck('work_area_id')
        ->map(fn ($id): int => (int) $id)
        ->values()
        ->all();
}

// reschedule -----------------------------------------------------------------------------------

it('mengubah jam pesanan Menunggu: slot lama dilepas, slot baru ditempati; durasi, area, teknisi, dan harga tetap (T-206, FR-04.2)', function () {
    $area = Scenario::area('A1');
    $service = Scenario::service(90, '300000.00');
    $teknisi = Scenario::teknisi();
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // 10:00-11:30
    $booking->update(['technician_id' => $teknisi->id]);
    $code = $booking->booking_code;

    $result = $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $this->kasir);

    expect($result->start_at->format('Y-m-d H:i'))->toBe('2026-12-08 14:00')
        ->and($result->end_at->format('Y-m-d H:i'))->toBe('2026-12-08 15:30')
        ->and($result->work_area_id)->toBe($area->id)
        ->and($result->technician_id)->toBe($teknisi->id)
        ->and($result->stage)->toBe(Stage::Menunggu)
        ->and($result->booking_code)->toBe($code)
        ->and($result->price)->toBe('300000.00')
        ->and($result->slots)->toHaveCount(3)
        ->and(scheduleSlotTimes($booking))->toBe(['14:00', '14:30', '15:00']);

    $stored = $booking->fresh();
    expect($stored->start_at->format('H:i'))->toBe('14:00')
        ->and($stored->end_at->format('H:i'))->toBe('15:30');

    // Jam lama langsung bisa dipesan lagi. Ubah jam bukan perubahan tahap, jadi tidak ada stage log baru.
    $next = Scenario::booking($service, '2026-12-08 10:00');
    expect($next->work_area_id)->toBe($area->id)
        ->and(Scenario::logs($booking))->toBe([[null, 'menunggu', null, null]]);
});

it('boleh pindah tanggal; batas buka dan tutup dihormati (mulai tepat jam buka, selesai tepat jam tutup, hari ke-30)', function () {
    Scenario::area('A1');
    $service = Scenario::service(90);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    $this->bookings->reschedule($booking, jakarta('2026-12-09 08:00'), $this->kasir);
    expect($booking->start_at->format('Y-m-d H:i'))->toBe('2026-12-09 08:00');

    $this->bookings->reschedule($booking, jakarta('2026-12-09 19:30'), $this->kasir); // selesai 21:00 tepat
    expect($booking->end_at->format('H:i'))->toBe('21:00')
        ->and(scheduleSlotTimes($booking))->toBe(['19:30', '20:00', '20:30']);

    $this->bookings->reschedule($booking, jakarta('2027-01-06 10:00'), $this->kasir); // 30 hari dari 2026-12-07
    expect($booking->fresh()->start_at->format('Y-m-d H:i'))->toBe('2027-01-06 10:00');
});

it('jam hari ini harus benar-benar di depan: tepat sekarang ditolak, setelahnya diterima', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    $this->travelTo(jakarta('2026-12-07 09:30:00'));

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-07 09:30'), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['time'][0])->toContain('sudah lewat');
    }

    $this->bookings->reschedule($booking, jakarta('2026-12-07 10:00'), $this->kasir);

    expect($booking->fresh()->start_at->format('Y-m-d H:i'))->toBe('2026-12-07 10:00');
});

it('geser jam yang tumpang tindih dengan jam sendiri bukan bentrok (slot milik pesanan sendiri tidak dihitung)', function () {
    Scenario::area('A1'); // satu area: bila slot sendiri dihitung, geseran ini pasti bentrok
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // 10:00, 10:30

    $this->bookings->reschedule($booking, jakarta('2026-12-08 10:30'), $this->kasir);
    expect(scheduleSlotTimes($booking))->toBe(['10:30', '11:00']);

    $this->bookings->reschedule($booking, jakarta('2026-12-08 10:00'), $this->kasir);
    expect(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
});

it('jam yang sama dengan jam sekarang adalah no-op: slot tidak dihapus dan dibuat ulang', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $slotIds = BookingSlot::query()->where('booking_id', $booking->id)->orderBy('id')->pluck('id')->all();

    $result = $this->bookings->reschedule($booking, jakarta('2026-12-08 10:00'), $this->kasir);

    expect($result->start_at->format('H:i'))->toBe('10:00')
        ->and(BookingSlot::query()->where('booking_id', $booking->id)->orderBy('id')->pluck('id')->all())->toBe($slotIds);
});

it('area semula diutamakan walau area berurutan lebih awal juga kosong pada jam baru', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);

    Scenario::booking($service, '2026-12-08 10:00');               // mengisi A1
    $booking = Scenario::booking($service, '2026-12-08 10:00');    // A1 penuh, jadi A2
    expect($booking->work_area_id)->toBe($a2->id);

    $this->bookings->reschedule($booking, jakarta('2026-12-08 12:00'), $this->kasir);

    expect($booking->work_area_id)->toBe($a2->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a2->id]);
});

it('area semula terisi pada jam baru: dipilih area kosong pertama dan slot ikut berpindah area', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);

    $booking = Scenario::booking($service, '2026-12-08 10:00');    // A1
    $blocker = Scenario::booking($service, '2026-12-08 12:00');    // A1 juga (first-fit)
    expect($booking->work_area_id)->toBe($a1->id)->and($blocker->work_area_id)->toBe($a1->id);

    $result = $this->bookings->reschedule($booking, jakarta('2026-12-08 12:00'), $this->kasir);

    expect($result->work_area_id)->toBe($a2->id)
        ->and($booking->fresh()->work_area_id)->toBe($a2->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a2->id])
        ->and(scheduleSlotAreaIds($blocker))->toBe([$a1->id]);
});

it('bentrok: SlotTakenException berisi 3 jam terdekat (slot sendiri dianggap kosong), jadwal lama utuh (atomik)', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // 10:00, 10:30
    $other = Scenario::booking($service, '2026-12-08 11:00');   // 11:00, 11:30

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-08 11:00'), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        // 10:00 (jam semula sendiri) dan 09:30 hanya kosong bila slot pesanan ini dikecualikan.
        expect(array_column($e->nearestSlots, 'time'))->toBe(['10:00', '12:00', '09:30'])
            ->and($e->requestedTime)->toBe('11:00')
            ->and($e->getMessage())->toBe('Jam 11.00 sudah terisi. Pilih salah satu jam kosong terdekat.');
    }

    expect($booking->fresh()->start_at->format('H:i'))->toBe('10:00')
        ->and($booking->fresh()->end_at->format('H:i'))->toBe('11:00')
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30'])
        ->and(scheduleSlotTimes($other))->toBe(['11:00', '11:30']);
});

it('saran jam saat bentrok memakai durasi pesanan, bukan durasi layanan yang sudah diubah', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    Scenario::booking($service, '2026-12-08 11:00');

    // Layanan diperpanjang setelah pesanan dibuat; pesanan lama tetap 60 menit.
    $service->forceFill(['duration_minutes' => 120])->save();

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-08 11:00'), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect(array_column($e->nearestSlots, 'time'))->toBe(['10:00', '12:00', '09:30']);
    }

    // Layanan yang dinonaktifkan setelah pesanan dibuat pun tidak mengganggu perhitungan saran.
    $service->forceFill(['is_active' => false])->save();

    expect(fn () => $this->bookings->reschedule($booking, jakarta('2026-12-08 11:00'), $this->kasir))
        ->toThrow(SlotTakenException::class);
});

it('bentrok di tanggal yang penuh seharian: tanpa saran dan pesannya menjelaskan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    // Penghalang mentah memenuhi seluruh slot 2026-12-09 pada satu-satunya area.
    $blocker = Scenario::rawBookingAt('2026-12-09 08:00', 780, ['work_area_id' => $booking->work_area_id]);
    foreach (range(0, 25) as $index) {
        BookingSlot::query()->create([
            'booking_id' => $blocker->id,
            'work_area_id' => $booking->work_area_id,
            'slot_start' => jakarta('2026-12-09 08:00')->addMinutes($index * 30),
        ]);
    }

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-09 10:00'), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->nearestSlots)->toBe([])
            ->and($e->getMessage())->toBe('Jam 10.00 sudah terisi dan tidak ada jam kosong lain pada tanggal itu.');
    }

    expect(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
});

it('jam baru yang tidak valid ditolak dengan ValidationException dan jadwal lama tidak berubah', function (string $newStart, string $key, string $messagePart) {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    try {
        $this->bookings->reschedule($booking, jakarta($newStart), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key)
            ->and($e->errors()[$key][0])->toContain($messagePart);
    }

    expect($booking->fresh()->start_at->format('Y-m-d H:i'))->toBe('2026-12-08 10:00')
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
})->with([
    'bukan kelipatan 30 menit' => ['2026-12-08 10:15', 'time', 'kelipatan 30 menit'],
    'ada detiknya' => ['2026-12-08 10:00:30', 'time', 'kelipatan 30 menit'],
    'kemarin' => ['2026-12-06 10:00', 'date', 'masa lalu'],
    'hari ini tapi sudah lewat' => ['2026-12-07 09:00', 'time', 'sudah lewat'],
    'sebelum jam buka' => ['2026-12-08 07:30', 'time', 'jam tutup'],
    'selesai melewati jam tutup' => ['2026-12-08 20:30', 'time', 'melewati jam tutup'],
    'lebih dari 30 hari ke depan' => ['2027-01-07 10:00', 'date', '30 hari'],
]);

it('hari tutup (libur bengkel) ditolak sebagai galat tanggal', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    Holiday::query()->create(['date' => '2026-12-10', 'note' => 'Libur bengkel']);

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-10 10:00'), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['date'][0])->toContain('tutup');
    }

    expect(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
});

it('hanya pesanan Menunggu yang boleh diubah jamnya; tahap lain ditolak dengan BookingRuleViolation (409)', function (string $stage) {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $booking->update(['stage' => Stage::from($stage)]);

    try {
        $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $this->kasir);
        $this->fail('Seharusnya BookingRuleViolation.');
    } catch (BookingRuleViolation $e) {
        expect($e->getStatusCode())->toBe(409)
            ->and($e->getMessage())->toBe('Jam hanya dapat diubah untuk pesanan berstatus Menunggu.');
    }

    expect($booking->fresh()->start_at->format('H:i'))->toBe('10:00')
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
})->with(['dikerjakan', 'qc', 'selesai', 'diambil', 'batal']);

it('hanya Kasir yang boleh mengubah jam pesanan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    foreach ([Scenario::teknisi(), Scenario::pemilik()] as $actor) {
        expect(fn () => $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Kasir yang dapat mengubah jam pesanan.');
    }

    expect(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
});

it('instans basi: tahap yang sudah berubah di basis data terdeteksi di dalam transaksi', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    // Kasir lain sudah memajukan pesanan; salinan di tangan kita masih mengira Menunggu.
    DB::table('bookings')->where('id', $booking->id)->update(['stage' => Stage::Dikerjakan->value]);
    expect($booking->stage)->toBe(Stage::Menunggu);

    expect(fn () => $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'berstatus Menunggu');

    expect(scheduleSlotTimes($booking))->toBe(['10:00', '10:30'])
        ->and($booking->fresh()->start_at->format('H:i'))->toBe('10:00');
});

it('instans basi: jam yang sudah diubah pihak lain tidak membuat slot ganda, permintaan yang sama menjadi no-op', function () {
    Scenario::area('A1'); // satu area: salah hitung slot sendiri akan terlihat sebagai bentrok
    $service = Scenario::service(60);
    $mine = Scenario::booking($service, '2026-12-08 10:00');
    $theirs = Booking::query()->findOrFail($mine->id);

    $this->bookings->reschedule($theirs, jakarta('2026-12-08 11:00'), $this->kasir);
    $slotIds = BookingSlot::query()->where('booking_id', $mine->id)->orderBy('id')->pluck('id')->all();
    expect($mine->start_at->format('H:i'))->toBe('10:00'); // salinan kita basi

    $result = $this->bookings->reschedule($mine, jakarta('2026-12-08 11:00'), $this->kasir);

    expect($result->start_at->format('H:i'))->toBe('11:00')
        ->and(BookingSlot::query()->where('booking_id', $mine->id)->orderBy('id')->pluck('id')->all())->toBe($slotIds)
        ->and(scheduleSlotTimes($mine))->toBe(['11:00', '11:30']);

    // Dari kondisi terkini (11:00) pergeseran 30 menit tetap tidak bentrok dengan diri sendiri.
    $this->bookings->reschedule($mine, jakarta('2026-12-08 11:30'), $this->kasir);
    expect(scheduleSlotTimes($mine))->toBe(['11:30', '12:00']);
});

// moveArea -------------------------------------------------------------------------------------

it('memindahkan pesanan ke area kosong pada jam yang sama: slot dan area berpindah, area lama kosong lagi (T-206, FR-04.3)', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(90);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    expect($booking->work_area_id)->toBe($a1->id);

    $result = $this->bookings->moveArea($booking, $a2->id, $this->kasir);

    expect($result->work_area_id)->toBe($a2->id)
        ->and($result->workArea->name)->toBe('A2')
        ->and($result->start_at->format('H:i'))->toBe('10:00')
        ->and($result->end_at->format('H:i'))->toBe('11:30')
        ->and($result->slots)->toHaveCount(3)
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30', '11:00'])
        ->and(scheduleSlotAreaIds($booking))->toBe([$a2->id])
        ->and($booking->fresh()->work_area_id)->toBe($a2->id);

    $next = Scenario::booking($service, '2026-12-08 10:00');
    expect($next->work_area_id)->toBe($a1->id);
});

it('area tujuan terisi sebagian: SlotTakenException menyebut jam yang terisi dan penempatan lama utuh (atomik)', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00'); // A1: 10:00, 10:30
    $other = Scenario::booking($service, '2026-12-08 10:30');   // A1 terisi pada 10:30, jadi A2: 10:30, 11:00
    expect($other->work_area_id)->toBe($a2->id);

    try {
        $this->bookings->moveArea($booking, $a2->id, $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->getMessage())->toBe('Area A2 sudah terisi 10.30-11.30. Pilih area atau jam lain.')
            ->and($e->requestedTime)->toBe('10:00')
            ->and($e->nearestSlots)->toBe([]);
    }

    expect($booking->fresh()->work_area_id)->toBe($a1->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a1->id])
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30'])
        ->and(scheduleSlotTimes($other))->toBe(['10:30', '11:00']);
});

it('area tujuan dipakai beberapa pesanan: semua jam terisi disebut, urut waktu', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking(Scenario::service(90), '2026-12-08 10:00'); // A1: 10:00, 10:30, 11:00
    $first = Scenario::booking($service, '2026-12-08 09:30');                // A1 terisi 10:00, jadi A2: 09:30, 10:00
    $second = Scenario::booking($service, '2026-12-08 10:30');               // A1 terisi, jadi A2: 10:30, 11:00
    expect($first->work_area_id)->toBe($a2->id)->and($second->work_area_id)->toBe($a2->id);

    try {
        $this->bookings->moveArea($booking, $a2->id, $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->getMessage())->toBe('Area A2 sudah terisi 09.30-10.30, 10.30-11.30. Pilih area atau jam lain.');
    }

    expect($booking->fresh()->work_area_id)->toBe($a1->id);
});

it('pindah area diizinkan saat Menunggu, Dikerjakan, dan QC', function (string $stage) {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $booking->update(['stage' => Stage::from($stage)]);

    $result = $this->bookings->moveArea($booking, $a2->id, $this->kasir);

    expect($result->work_area_id)->toBe($a2->id)
        ->and($result->stage)->toBe(Stage::from($stage))
        ->and(scheduleSlotAreaIds($booking))->toBe([$a2->id]);
})->with(['menunggu', 'dikerjakan', 'qc']);

it('pindah area ditolak saat Selesai, Diambil, atau Batal dengan BookingRuleViolation (409)', function (string $stage) {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $booking->update(['stage' => Stage::from($stage)]);

    try {
        $this->bookings->moveArea($booking, $a2->id, $this->kasir);
        $this->fail('Seharusnya BookingRuleViolation.');
    } catch (BookingRuleViolation $e) {
        expect($e->getStatusCode())->toBe(409)
            ->and($e->getMessage())->toContain('hanya dapat dipindahkan saat pesanan masih Menunggu, Dikerjakan, atau QC');
    }

    expect($booking->fresh()->work_area_id)->toBe($a1->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a1->id]);
})->with(['selesai', 'diambil', 'batal']);

it('mobil yang sedang dikerjakan (jam mulai sudah lewat) tetap bisa dipindah ke area kosong', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-07 10:00');

    $this->travelTo(jakarta('2026-12-07 10:20:00'));
    app(QueueService::class)->advanceStage($booking, $this->kasir);
    expect($booking->stage)->toBe(Stage::Dikerjakan);

    $result = $this->bookings->moveArea($booking, $a2->id, $this->kasir);

    expect($result->work_area_id)->toBe($a2->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a2->id]);
});

it('area tujuan harus aktif: area nonaktif atau tidak ada ditolak sebagai galat isian work_area_id', function (string $kind) {
    $a1 = Scenario::area('A1');
    $inactive = Scenario::area('A3', false);
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    $targetId = $kind === 'nonaktif' ? $inactive->id : 999999;

    try {
        $this->bookings->moveArea($booking, $targetId, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['work_area_id'][0])->toBe('Pilih area kerja yang aktif.');
    }

    expect($booking->fresh()->work_area_id)->toBe($a1->id)
        ->and(scheduleSlotAreaIds($booking))->toBe([$a1->id]);
})->with(['nonaktif', 'tidak ada']);

it('memindahkan ke area yang sama adalah no-op: slot tidak dihapus dan dibuat ulang', function () {
    $a1 = Scenario::area('A1');
    Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $slotIds = BookingSlot::query()->where('booking_id', $booking->id)->orderBy('id')->pluck('id')->all();

    $result = $this->bookings->moveArea($booking, $a1->id, $this->kasir);

    expect($result->work_area_id)->toBe($a1->id)
        ->and(BookingSlot::query()->where('booking_id', $booking->id)->orderBy('id')->pluck('id')->all())->toBe($slotIds);
});

it('hanya Kasir yang boleh memindahkan area kerja', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    foreach ([Scenario::teknisi(), Scenario::pemilik()] as $actor) {
        expect(fn () => $this->bookings->moveArea($booking, $a2->id, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Kasir yang dapat memindahkan area kerja.');
    }

    expect($booking->fresh()->work_area_id)->not->toBe($a2->id);
});

it('instans basi: tahap yang sudah Selesai terdeteksi di dalam transaksi saat pindah area', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    DB::table('bookings')->where('id', $booking->id)->update(['stage' => Stage::Selesai->value]);

    expect(fn () => $this->bookings->moveArea($booking, $a2->id, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'hanya dapat dipindahkan');

    expect($booking->fresh()->work_area_id)->not->toBe($a2->id);
});

// cancel ---------------------------------------------------------------------------------------

it('membatalkan pesanan Menunggu: slot dibebaskan, jam dibuka lagi, alasan tersimpan di pesanan dan stage log (T-206, FR-04.4)', function () {
    $area = Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $other = Scenario::booking($service, '2026-12-08 12:00');

    $availability = app(AvailabilityService::class);
    $isFree = fn (string $time): bool => collect($availability->getAvailableSlots($service, CarSize::Sedang, '2026-12-08'))
        ->firstWhere('time', $time)['available'];

    expect($isFree('10:00'))->toBeFalse();

    $result = $this->bookings->cancel($booking, '  Pelanggan membatalkan lewat telepon  ', $this->kasir);

    expect($result->stage)->toBe(Stage::Batal)
        ->and($result->cancel_reason)->toBe('Pelanggan membatalkan lewat telepon')
        ->and($result->slots)->toHaveCount(0)
        ->and($result->relationLoaded('customer'))->toBeTrue()
        ->and($booking->fresh()->stage)->toBe(Stage::Batal)
        ->and($booking->fresh()->cancel_reason)->toBe('Pelanggan membatalkan lewat telepon')
        ->and(scheduleSlotTimes($booking))->toBe([])
        ->and(scheduleSlotTimes($other))->toBe(['12:00', '12:30'])
        ->and($isFree('10:00'))->toBeTrue()
        ->and($isFree('12:00'))->toBeFalse()
        ->and(Scenario::logs($booking))->toBe([
            [null, 'menunggu', null, null],
            ['menunggu', 'batal', $this->kasir->id, 'Pelanggan membatalkan lewat telepon'],
        ]);

    // Jam yang dilepas bisa langsung dipesan pelanggan lain.
    expect(Scenario::booking($service, '2026-12-08 10:00')->work_area_id)->toBe($area->id);
});

it('TC-07: pesanan berstatus Dikerjakan tidak dapat dibatalkan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    app(QueueService::class)->advanceStage($booking, $this->kasir); // Menunggu -> Dikerjakan
    expect($booking->stage)->toBe(Stage::Dikerjakan);

    try {
        $this->bookings->cancel($booking, 'Salah input', $this->kasir);
        $this->fail('Seharusnya BookingRuleViolation.');
    } catch (BookingRuleViolation $e) {
        expect($e->getStatusCode())->toBe(409)
            ->and($e->getMessage())->toBe('Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');
    }

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and($booking->fresh()->cancel_reason)->toBeNull()
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30'])
        ->and(Scenario::logs($booking))->toBe([
            [null, 'menunggu', null, null],
            ['menunggu', 'dikerjakan', $this->kasir->id, null],
        ]);
});

it('tahap lain (QC, Selesai, Diambil, Batal) juga tidak dapat dibatalkan', function (string $stage) {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $booking->update(['stage' => Stage::from($stage)]);

    expect(fn () => $this->bookings->cancel($booking, 'Salah input', $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Hanya pesanan berstatus Menunggu');

    expect($booking->fresh()->stage)->toBe(Stage::from($stage))
        ->and($booking->fresh()->cancel_reason)->toBeNull()
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
})->with(['qc', 'selesai', 'diambil', 'batal']);

it('alasan pembatalan wajib dan paling banyak 255 karakter; pesanan tidak berubah bila ditolak', function (string $reason, string $message) {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    try {
        $this->bookings->cancel($booking, $reason, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['reason'][0])->toBe($message);
    }

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu)
        ->and($booking->fresh()->cancel_reason)->toBeNull()
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30'])
        ->and(Scenario::logs($booking))->toBe([[null, 'menunggu', null, null]]);
})->with([
    'kosong' => ['', 'Tulis alasan agar tercatat di riwayat.'],
    'hanya spasi' => ["  \t  ", 'Tulis alasan agar tercatat di riwayat.'],
    '256 karakter' => [str_repeat('a', 256), 'Alasan maksimal 255 karakter.'],
]);

it('alasan tepat 255 karakter (termasuk huruf bertanda) diterima', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $reason = str_repeat('é', 255);

    $this->bookings->cancel($booking, $reason, $this->kasir);

    expect($booking->fresh()->cancel_reason)->toBe($reason)
        ->and(Scenario::logs($booking)[1][3])->toBe($reason);
});

it('pesanan Menunggu yang jamnya sudah lewat (pelanggan tidak datang) tetap bisa dibatalkan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    $this->travelTo(jakarta('2026-12-08 11:30:00'));
    $this->bookings->cancel($booking, 'Pelanggan tidak datang', $this->kasir);

    expect($booking->fresh()->stage)->toBe(Stage::Batal)
        ->and(scheduleSlotTimes($booking))->toBe([]);
});

it('hanya Kasir yang boleh membatalkan pesanan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    foreach ([Scenario::teknisi(), Scenario::pemilik()] as $actor) {
        expect(fn () => $this->bookings->cancel($booking, 'Alasan', $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Kasir yang dapat membatalkan pesanan.');
    }

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu)
        ->and(scheduleSlotTimes($booking))->toBe(['10:00', '10:30']);
});

it('instans basi: pembatalan ganda ditolak di transaksi kedua dan hanya satu log Batal tercatat', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $stale = Booking::query()->findOrFail($booking->id);

    $this->bookings->cancel($booking, 'Batal pertama', $this->kasir);

    expect($stale->stage)->toBe(Stage::Menunggu); // salinan basi masih mengira Menunggu
    expect(fn () => $this->bookings->cancel($stale, 'Batal kedua', $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Hanya pesanan berstatus Menunggu');

    expect(Scenario::logs($booking))->toBe([
        [null, 'menunggu', null, null],
        ['menunggu', 'batal', $this->kasir->id, 'Batal pertama'],
    ])->and($booking->fresh()->cancel_reason)->toBe('Batal pertama');
});

// jejak log dan perebutan jam --------------------------------------------------------------------

it('ubah jam dan pindah area dicatat ke log aplikasi sebagai jejak audit ringan', function () {
    Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $kasirId = $this->kasir->id;

    Log::spy();

    $this->bookings->reschedule($booking, jakarta('2026-12-08 12:00'), $this->kasir);
    $this->bookings->moveArea($booking, $a2->id, $this->kasir);

    // Urutan penting pada spy Mockery: with() dulu, baru once(), agar hitungan hanya untuk pemanggilan yang cocok.
    Log::shouldHaveReceived('info')->with('booking.rescheduled', Mockery::on(
        fn (array $context): bool => $context['booking_id'] === $booking->id
            && $context['from'] === '2026-12-08 10:00'
            && $context['to'] === '2026-12-08 12:00'
            && $context['actor_id'] === $kasirId,
    ))->once();
    Log::shouldHaveReceived('info')->with('booking.area_moved', Mockery::on(
        fn (array $context): bool => $context['booking_id'] === $booking->id
            && $context['to_area_id'] === $a2->id
            && $context['actor_id'] === $kasirId,
    ))->once();
});

it('perebutan jam antara ubah jam dan pemesanan baru (simulasi berurutan): pemenang pertama, yang kedua mendapat SlotTakenException', function () {
    $area = Scenario::area('A1');
    $service = Scenario::service(60);
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    // 1) Ubah jam menang atas 14:00; pemesanan baru di 14:00 kalah.
    $this->bookings->reschedule($booking, jakarta('2026-12-08 14:00'), $this->kasir);
    expect(fn () => Scenario::booking($service, '2026-12-08 14:00'))->toThrow(SlotTakenException::class);

    // 2) Jam 10:00 yang dilepas langsung bisa dipesan orang lain.
    $released = Scenario::booking($service, '2026-12-08 10:00');
    expect($released->work_area_id)->toBe($area->id);

    // 3) Pemesanan baru menang atas 16:00; ubah jam ke 16:00 kalah dan jadwal lama utuh.
    $winner = Scenario::booking($service, '2026-12-08 16:00');
    expect(fn () => $this->bookings->reschedule($booking, jakarta('2026-12-08 16:00'), $this->kasir))
        ->toThrow(SlotTakenException::class);
    expect(scheduleSlotTimes($booking))->toBe(['14:00', '14:30'])
        ->and(scheduleSlotTimes($winner))->toBe(['16:00', '16:30']);

    // 4) Pembatalan melepas slot; penggantinya bisa masuk. Tidak ada slot ganda di mana pun.
    $this->bookings->cancel($released, 'Batal', $this->kasir);
    Scenario::booking($service, '2026-12-08 10:00');

    $duplicates = BookingSlot::query()
        ->select('work_area_id', 'slot_start')
        ->groupBy('work_area_id', 'slot_start')
        ->havingRaw('COUNT(*) > 1')
        ->get();

    expect($duplicates)->toHaveCount(0)
        ->and(BookingSlot::query()->count())->toBe(6); // 3 pesanan aktif x 2 slot (yang dibatalkan tidak menyisakan slot)
});
