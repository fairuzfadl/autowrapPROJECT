<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\BookingStageLog;
use App\Services\QueueService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 12:00:00')); // Senin
    Scenario::businessHours();
    $this->queue = app(QueueService::class);
});

// todayBoard dan stageCounts -------------------------------------------------------------------

it('todayBoard memuat pesanan hari itu saja, tanpa Batal, urut jam mulai, dengan relasi ter-eager-load (T-203, FR-06.1)', function () {
    $late = Scenario::rawBookingAt('2026-12-07 14:00', 60, [], Stage::Menunggu);
    $first = Scenario::rawBookingAt('2026-12-07 08:00', 60, [], Stage::Selesai);
    $middle = Scenario::rawBookingAt('2026-12-07 10:00', 60, [], Stage::Dikerjakan);
    Scenario::rawBookingAt('2026-12-07 11:00', 60, [], Stage::Batal);          // batal: tidak tampil
    Scenario::rawBookingAt('2026-12-06 10:00', 60, [], Stage::Menunggu);       // kemarin
    Scenario::rawBookingAt('2026-12-08 10:00', 60, [], Stage::Menunggu);       // besok

    $board = $this->queue->todayBoard();

    expect($board->pluck('id')->all())->toBe([$first->id, $middle->id, $late->id]);

    $row = $board->first();
    expect($row->relationLoaded('customer'))->toBeTrue()
        ->and($row->relationLoaded('vehicle'))->toBeTrue()
        ->and($row->relationLoaded('service'))->toBeTrue()
        ->and($row->relationLoaded('workArea'))->toBeTrue()
        ->and($row->relationLoaded('technician'))->toBeTrue();
});

it('todayBoard menyetel is_late terhitung (bukan tersimpan) sesuai definisi Terlambat', function () {
    // Sekarang 12:00.
    $overdue = Scenario::rawBookingAt('2026-12-07 10:00', 60, [], Stage::Dikerjakan); // end 11:00 -> terlambat
    $exactly = Scenario::rawBookingAt('2026-12-07 11:00', 60, [], Stage::Dikerjakan); // end 12:00 -> belum
    $done = Scenario::rawBookingAt('2026-12-07 08:00', 60, [], Stage::Selesai);       // selesai -> tidak pernah
    $future = Scenario::rawBookingAt('2026-12-07 15:00', 60, [], Stage::Menunggu);

    $board = $this->queue->todayBoard()->keyBy('id');

    expect($board[$overdue->id]->is_late)->toBeTrue()
        ->and($board[$exactly->id]->is_late)->toBeFalse()
        ->and($board[$done->id]->is_late)->toBeFalse()
        ->and($board[$future->id]->is_late)->toBeFalse()
        ->and($board[$overdue->id]->toArray())->toHaveKey('is_late')
        ->and(Booking::query()->find($overdue->id)->getAttributes())->not->toHaveKey('is_late');

    // Aman bila model papan disimpan ulang: is_late bukan kolom.
    $board[$overdue->id]->update(['cancel_reason' => null, 'stage' => Stage::Qc]);
    expect($overdue->fresh()->stage)->toBe(Stage::Qc);
});

it('todayBoard menerima tanggal lain dan mengikuti tanggal lokal Asia/Jakarta pada batas hari', function () {
    $late = Scenario::rawBookingAt('2026-12-08 00:00', 30, [], Stage::Menunggu);
    $evening = Scenario::rawBookingAt('2026-12-07 23:30', 30, [], Stage::Menunggu);
    $morning = Scenario::rawBookingAt('2026-12-07 00:00', 30, [], Stage::Menunggu);

    $today = $this->queue->todayBoard();
    $tomorrow = $this->queue->todayBoard(jakarta('2026-12-08 09:00'));

    expect($today->pluck('id')->all())->toBe([$morning->id, $evening->id])
        ->and($tomorrow->pluck('id')->all())->toBe([$late->id]);

    // 20:00 UTC tanggal 7 = 03:00 Jakarta tanggal 8.
    $viaUtc = $this->queue->todayBoard(CarbonImmutable::parse('2026-12-07 20:00:00', 'UTC'));
    expect($viaUtc->pluck('id')->all())->toBe([$late->id]);
});

it('stageCounts menghitung per tahap dan Terlambat untuk hari itu tanpa Batal', function () {
    Scenario::rawBookingAt('2026-12-07 09:00', 60, [], Stage::Menunggu);   // end 10:00 -> terlambat
    Scenario::rawBookingAt('2026-12-07 13:00', 60, [], Stage::Menunggu);
    Scenario::rawBookingAt('2026-12-07 10:00', 60, [], Stage::Dikerjakan); // terlambat
    Scenario::rawBookingAt('2026-12-07 11:30', 60, [], Stage::Dikerjakan); // end 12:30
    Scenario::rawBookingAt('2026-12-07 08:00', 60, [], Stage::Qc);         // terlambat
    Scenario::rawBookingAt('2026-12-07 08:00', 60, [], Stage::Selesai);
    Scenario::rawBookingAt('2026-12-07 08:30', 60, [], Stage::Diambil);
    Scenario::rawBookingAt('2026-12-07 09:30', 60, [], Stage::Batal);
    Scenario::rawBookingAt('2026-12-08 09:00', 60, [], Stage::Menunggu);   // besok

    expect($this->queue->stageCounts())->toBe([
        'menunggu' => 2,
        'dikerjakan' => 2,
        'qc' => 1,
        'selesai' => 1,
        'diambil' => 1,
        'late' => 3,
        'total' => 7,
    ]);
});

it('stageCounts sama dengan hitungan dari todayBoard dan bernilai nol bila hari kosong', function () {
    foreach ([[8, Stage::Menunggu], [9, Stage::Dikerjakan], [10, Stage::Qc], [14, Stage::Menunggu], [8, Stage::Selesai]] as [$hour, $stage]) {
        Scenario::rawBookingAt(sprintf('2026-12-07 %02d:00', $hour), 60, [], $stage);
    }

    $board = $this->queue->todayBoard();
    $counts = $this->queue->stageCounts();

    expect($counts['late'])->toBe($board->where('is_late', true)->count())
        ->and($counts['total'])->toBe($board->count());

    expect($this->queue->stageCounts(jakarta('2026-12-20')))->toBe([
        'menunggu' => 0, 'dikerjakan' => 0, 'qc' => 0, 'selesai' => 0, 'diambil' => 0, 'late' => 0, 'total' => 0,
    ]);
});

// history --------------------------------------------------------------------------------------

it('history mengurutkan log menurut waktu lalu id dan memuat pengubahnya', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking();

    // Disisipkan tidak berurutan: id kecil tetapi waktunya belakangan.
    $later = BookingStageLog::query()->create([
        'booking_id' => $booking->id, 'from_stage' => Stage::Dikerjakan, 'to_stage' => Stage::Qc,
        'changed_by' => $kasir->id, 'reason' => null, 'changed_at' => jakarta('2026-12-07 11:00:00'),
    ]);
    $earlier = BookingStageLog::query()->create([
        'booking_id' => $booking->id, 'from_stage' => null, 'to_stage' => Stage::Menunggu,
        'changed_by' => null, 'reason' => null, 'changed_at' => jakarta('2026-12-07 09:00:00'),
    ]);
    $sameSecondA = BookingStageLog::query()->create([
        'booking_id' => $booking->id, 'from_stage' => Stage::Menunggu, 'to_stage' => Stage::Dikerjakan,
        'changed_by' => $kasir->id, 'reason' => null, 'changed_at' => jakarta('2026-12-07 10:00:00'),
    ]);

    $logs = $this->queue->history($booking, $kasir);

    expect($logs->pluck('id')->all())->toBe([$earlier->id, $sameSecondA->id, $later->id])
        ->and($logs->every(fn (BookingStageLog $log) => $log->relationLoaded('changedBy')))->toBeTrue()
        ->and($logs->first()->changedBy)->toBeNull()
        ->and($logs->last()->changedBy->is($kasir))->toBeTrue();
});

it('history: Kasir dan Pemilik melihat pesanan mana pun, Teknisi hanya miliknya (FR-07.2)', function () {
    $teknisi = Scenario::teknisi();
    $lain = Scenario::teknisi();
    $milikTeknisi = Scenario::rawBooking(['technician_id' => $teknisi->id]);
    $milikLain = Scenario::rawBooking(['technician_id' => $lain->id]);
    $tanpaTeknisi = Scenario::rawBooking();
    BookingStageLog::query()->create([
        'booking_id' => $milikLain->id, 'from_stage' => null, 'to_stage' => Stage::Menunggu, 'changed_by' => null,
    ]);

    expect($this->queue->history($milikTeknisi, $teknisi))->toHaveCount(0);
    expect($this->queue->history($milikLain, Scenario::kasir()))->toHaveCount(1)
        ->and($this->queue->history($milikLain, Scenario::pemilik()))->toHaveCount(1);

    expect(fn () => $this->queue->history($milikLain, $teknisi))
        ->toThrow(AuthorizationException::class, 'milik Anda');
    expect(fn () => $this->queue->history($tanpaTeknisi, $teknisi))
        ->toThrow(AuthorizationException::class);
});

// tasksFor -------------------------------------------------------------------------------------

it('tasksFor hanya memuat tugas teknisi itu pada tanggalnya, tanpa Batal, urut jam, dengan penanda foto dan is_late (T-203)', function () {
    $teknisi = Scenario::teknisi();
    $lain = Scenario::teknisi();

    $afternoon = Scenario::rawBookingAt('2026-12-07 14:00', 60, ['technician_id' => $teknisi->id], Stage::Menunggu);
    $morning = Scenario::rawBookingAt('2026-12-07 09:00', 60, ['technician_id' => $teknisi->id], Stage::Dikerjakan); // end 10:00 -> terlambat
    Scenario::rawBookingAt('2026-12-07 10:00', 60, ['technician_id' => $teknisi->id], Stage::Batal);
    Scenario::rawBookingAt('2026-12-08 10:00', 60, ['technician_id' => $teknisi->id], Stage::Menunggu);
    Scenario::rawBookingAt('2026-12-07 10:00', 60, ['technician_id' => $lain->id], Stage::Menunggu);
    Scenario::rawBookingAt('2026-12-07 11:00', 60, ['technician_id' => null], Stage::Menunggu);

    BookingPhoto::query()->create([
        'booking_id' => $morning->id, 'type' => PhotoType::Sebelum, 'file_path' => 'booking-photos/x/a.jpg', 'uploaded_by' => $teknisi->id,
    ]);
    BookingPhoto::query()->create([
        'booking_id' => $morning->id, 'type' => PhotoType::Sebelum, 'file_path' => 'booking-photos/x/b.jpg', 'uploaded_by' => $teknisi->id,
    ]);

    $tasks = $this->queue->tasksFor($teknisi);

    expect($tasks->pluck('id')->all())->toBe([$morning->id, $afternoon->id])
        ->and($tasks[0]->has_before_photo)->toBeTrue()
        ->and($tasks[0]->has_after_photo)->toBeFalse()
        ->and($tasks[0]->is_late)->toBeTrue()
        ->and($tasks[1]->has_before_photo)->toBeFalse()
        ->and($tasks[1]->has_after_photo)->toBeFalse()
        ->and($tasks[1]->is_late)->toBeFalse()
        ->and($tasks[0]->relationLoaded('vehicle'))->toBeTrue()
        ->and($tasks[0]->relationLoaded('service'))->toBeTrue()
        ->and($tasks[0]->relationLoaded('workArea'))->toBeTrue();

    // Foto sesudah dan tanggal lain.
    BookingPhoto::query()->create([
        'booking_id' => $afternoon->id, 'type' => PhotoType::Sesudah, 'file_path' => 'booking-photos/x/c.jpg', 'uploaded_by' => $teknisi->id,
    ]);
    $tomorrow = $this->queue->tasksFor($teknisi, jakarta('2026-12-08'));

    expect($this->queue->tasksFor($teknisi)[1]->has_after_photo)->toBeTrue()
        ->and($tomorrow)->toHaveCount(1)
        ->and($tomorrow[0]->is_late)->toBeFalse();
});

it('tasksFor mengembalikan koleksi kosong bila tidak ada tugas', function () {
    expect($this->queue->tasksFor(Scenario::teknisi()))->toHaveCount(0);
});

// assignTechnician -----------------------------------------------------------------------------

it('Kasir menugaskan, mengganti, dan mencabut teknisi tanpa menulis stage log (T-204, temuan SDD #2)', function () {
    $kasir = Scenario::kasir();
    $dedi = Scenario::teknisi(['name' => 'Dedi']);
    $eko = Scenario::teknisi(['name' => 'Eko']);
    $booking = Scenario::rawBooking();

    $returned = $this->queue->assignTechnician($booking, $dedi->id, $kasir);
    expect($returned->technician_id)->toBe($dedi->id)
        ->and($returned->technician->is($dedi))->toBeTrue()
        ->and($booking->fresh()->technician_id)->toBe($dedi->id);

    $this->queue->assignTechnician($booking, $eko->id, $kasir);
    expect($booking->fresh()->technician_id)->toBe($eko->id);

    $this->queue->assignTechnician($booking, null, $kasir);
    expect($booking->fresh()->technician_id)->toBeNull()
        ->and($booking->technician)->toBeNull();

    expect(Scenario::logs($booking))->toBe([]);
});

it('penugasan teknisi yang sama tidak mengubah apa pun', function () {
    $kasir = Scenario::kasir();
    $dedi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => $dedi->id]);
    $updatedAt = $booking->fresh()->updated_at;

    $this->travelTo(jakarta('2026-12-07 12:30:00'));
    $this->queue->assignTechnician($booking, $dedi->id, $kasir);

    expect($booking->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('menolak teknisi yang nonaktif, bukan berperan teknisi, atau tidak ada (kunci technician_id)', function (string $kind) {
    $booking = Scenario::rawBooking();
    $targetId = match ($kind) {
        'nonaktif' => Scenario::teknisi(['is_active' => false])->id,
        'kasir' => Scenario::kasir()->id,
        'pemilik' => Scenario::pemilik()->id,
        'tidak ada' => 999999,
    };

    try {
        $this->queue->assignTechnician($booking, $targetId, Scenario::kasir());
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('technician_id');
    }

    expect($booking->fresh()->technician_id)->toBeNull();
})->with(['nonaktif', 'kasir', 'pemilik', 'tidak ada']);

it('penugasan ditolak setelah pesanan Selesai, Diambil, atau Batal tetapi boleh saat masih berjalan', function () {
    $kasir = Scenario::kasir();
    $teknisi = Scenario::teknisi();

    foreach ([Stage::Menunggu, Stage::Dikerjakan, Stage::Qc] as $stage) {
        $booking = Scenario::rawBooking([], $stage);
        $this->queue->assignTechnician($booking, $teknisi->id, $kasir);
        expect($booking->fresh()->technician_id)->toBe($teknisi->id);
    }

    foreach ([Stage::Selesai, Stage::Diambil, Stage::Batal] as $stage) {
        $booking = Scenario::rawBooking([], $stage);
        expect(fn () => $this->queue->assignTechnician($booking, $teknisi->id, $kasir))
            ->toThrow(BookingRuleViolation::class);
        expect($booking->fresh()->technician_id)->toBeNull();
    }
});

it('hanya Kasir yang boleh menugaskan teknisi', function () {
    $booking = Scenario::rawBooking();
    $teknisi = Scenario::teknisi();

    foreach ([Scenario::pemilik(), $teknisi] as $actor) {
        expect(fn () => $this->queue->assignTechnician($booking, $teknisi->id, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Kasir');
    }

    expect($booking->fresh()->technician_id)->toBeNull();
});
