<?php

use App\Enums\Stage;
use App\Events\BookingFinished;
use App\Events\BookingMarkedSelesai;
use App\Events\BookingRevertedFromSelesai;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\StageTransitionNotAllowed;
use App\Models\Booking;
use App\Services\QueueService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    Scenario::businessHours();
    $this->queue = app(QueueService::class);
});

// advanceStage ---------------------------------------------------------------------------------

it('Kasir memajukan pesanan satu tahap demi satu sampai Diambil dan mencatat setiap log (T-201, FR-07.1)', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking();

    $expected = [Stage::Dikerjakan, Stage::Qc, Stage::Selesai, Stage::Diambil];

    foreach ($expected as $stage) {
        $returned = $this->queue->advanceStage($booking, $kasir);

        expect($returned->stage)->toBe($stage)
            ->and($booking->stage)->toBe($stage) // instans pemanggil ikut tersinkron
            ->and($booking->fresh()->stage)->toBe($stage);
    }

    expect(Scenario::logs($booking))->toBe([
        ['menunggu', 'dikerjakan', $kasir->id, null],
        ['dikerjakan', 'qc', $kasir->id, null],
        ['qc', 'selesai', $kasir->id, null],
        ['selesai', 'diambil', $kasir->id, null],
    ]);
});

it('Teknisi memajukan pesanan miliknya dari Menunggu ke Dikerjakan lalu QC (FR-07.1)', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => $teknisi->id]);

    $this->queue->advanceStage($booking, $teknisi);
    $this->queue->advanceStage($booking, $teknisi);

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking))->toBe([
            ['menunggu', 'dikerjakan', $teknisi->id, null],
            ['dikerjakan', 'qc', $teknisi->id, null],
        ]);
});

it('TC-04: Teknisi tidak bisa memajukan pesanan milik teknisi lain (403)', function () {
    $pemilikTugas = Scenario::teknisi();
    $lain = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => $pemilikTugas->id]);

    expect(fn () => $this->queue->advanceStage($booking, $lain))
        ->toThrow(StageTransitionNotAllowed::class, 'bukan tugas Anda');

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu)
        ->and(Scenario::logs($booking))->toBe([]);
});

it('TC-04: Teknisi tidak bisa memajukan pesanan yang belum ditugaskan', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => null]);

    expect(fn () => $this->queue->advanceStage($booking, $teknisi))
        ->toThrow(StageTransitionNotAllowed::class);

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu);
});

it('TC-05: Teknisi tidak bisa menandai Selesai walau pesanan miliknya dan sudah QC (403)', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => $teknisi->id], Stage::Qc);

    Event::fake([BookingMarkedSelesai::class, BookingFinished::class]);

    expect(fn () => $this->queue->advanceStage($booking, $teknisi))
        ->toThrow(StageTransitionNotAllowed::class, 'sampai tahap QC');

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking))->toBe([]);
    Event::assertNothingDispatched();
});

it('StageTransitionNotAllowed adalah AuthorizationException sehingga berujung 403', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => Scenario::teknisi()->id]);

    expect(fn () => $this->queue->advanceStage($booking, $teknisi))
        ->toThrow(AuthorizationException::class);
});

it('Pemilik hanya membaca: tidak boleh memajukan maupun memundurkan tahap', function () {
    $pemilik = Scenario::pemilik();
    $booking = Scenario::rawBooking([], Stage::Dikerjakan);

    expect(fn () => $this->queue->advanceStage($booking, $pemilik))
        ->toThrow(StageTransitionNotAllowed::class, 'Pemilik');
    expect(fn () => $this->queue->rollbackStage($booking, 'Salah tekan', $pemilik))
        ->toThrow(StageTransitionNotAllowed::class);

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and(Scenario::logs($booking))->toBe([]);
});

it('pesanan Diambil dan Batal tidak bisa dimajukan lagi', function (Stage $stage) {
    $booking = Scenario::rawBooking([], $stage);

    expect(fn () => $this->queue->advanceStage($booking, Scenario::kasir()))
        ->toThrow(BookingRuleViolation::class);

    expect($booking->fresh()->stage)->toBe($stage)
        ->and(Scenario::logs($booking))->toBe([]);
})->with([Stage::Diambil, Stage::Batal]);

it('menolak bila tahap di layar pengguna sudah basi (klik ganda) dan tidak memajukan dua tahap', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking();

    // Klik pertama: Menunggu -> Dikerjakan.
    $this->queue->advanceStage($booking, $kasir, expectedFrom: Stage::Menunggu);

    // Klik kedua dari layar yang masih menampilkan Menunggu.
    expect(fn () => $this->queue->advanceStage(Booking::query()->find($booking->id), $kasir, expectedFrom: Stage::Menunggu))
        ->toThrow(BookingRuleViolation::class, 'sudah berubah menjadi Dikerjakan');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and(Scenario::logs($booking))->toHaveCount(1);

    // expectedFrom yang cocok diterima.
    $this->queue->advanceStage($booking, $kasir, expectedFrom: Stage::Dikerjakan);
    expect($booking->fresh()->stage)->toBe(Stage::Qc);
});

it('bekerja dari tahap terkini di basis data walau instans pesanan yang dibawa sudah basi', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking();
    $stale = Booking::query()->find($booking->id); // Menunggu

    $this->queue->advanceStage($booking, $kasir); // basis data: Dikerjakan

    $this->queue->advanceStage($stale, $kasir);   // dari Dikerjakan, bukan dari Menunggu

    expect($stale->stage)->toBe(Stage::Qc)
        ->and($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking)[1])->toBe(['dikerjakan', 'qc', $kasir->id, null]);
});

it('mengirim BookingMarkedSelesai dan BookingFinished tepat sekali hanya saat menjadi Selesai', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking();
    Event::fake([BookingMarkedSelesai::class, BookingFinished::class, BookingRevertedFromSelesai::class]);

    $this->queue->advanceStage($booking, $kasir); // dikerjakan
    $this->queue->advanceStage($booking, $kasir); // qc
    Event::assertNothingDispatched();

    $this->queue->advanceStage($booking, $kasir); // selesai
    Event::assertDispatchedTimes(BookingMarkedSelesai::class, 1);
    Event::assertDispatchedTimes(BookingFinished::class, 1);
    Event::assertDispatched(
        BookingMarkedSelesai::class,
        fn (BookingMarkedSelesai $event) => $event->booking->is($booking) && $event->actor->is($kasir)
            && $event->booking->stage === Stage::Selesai,
    );

    $this->queue->advanceStage($booking, $kasir); // diambil
    Event::assertDispatchedTimes(BookingMarkedSelesai::class, 1);
    Event::assertDispatchedTimes(BookingFinished::class, 1);
    Event::assertNotDispatched(BookingRevertedFromSelesai::class);
});

it('BookingMarkedSelesai berjalan di dalam transaksi dan BookingFinished baru setelah commit', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking([], Stage::Qc);
    $baseLevel = DB::transactionLevel();
    $levels = [];

    Event::listen(BookingMarkedSelesai::class, function () use (&$levels) {
        $levels['sinkron'] = DB::transactionLevel();
    });
    Event::listen(BookingFinished::class, function () use (&$levels) {
        $levels['setelah_commit'] = DB::transactionLevel();
    });

    $this->queue->advanceStage($booking, $kasir);

    expect($levels['sinkron'])->toBeGreaterThan($baseLevel)
        ->and($levels['setelah_commit'])->toBe($baseLevel);
});

it('galat di listener sinkron membatalkan perubahan tahap dan BookingFinished tidak terkirim', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking([], Stage::Qc);
    $finished = 0;

    Event::listen(BookingMarkedSelesai::class, function () {
        throw new RuntimeException('Pengurangan stok gagal');
    });
    Event::listen(BookingFinished::class, function () use (&$finished) {
        $finished++;
    });

    expect(fn () => $this->queue->advanceStage($booking, $kasir))
        ->toThrow(RuntimeException::class, 'Pengurangan stok gagal');

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking))->toBe([])
        ->and($finished)->toBe(0);
});

it('BookingFinished ditunda sampai transaksi terluar commit dan dibuang bila transaksi terluar di-rollback', function () {
    $kasir = Scenario::kasir();
    $finished = 0;
    Event::listen(BookingFinished::class, function () use (&$finished) {
        $finished++;
    });

    $dibatalkan = Scenario::rawBooking([], Stage::Qc);
    DB::beginTransaction();
    $this->queue->advanceStage($dibatalkan, $kasir);
    expect($finished)->toBe(0);
    DB::rollBack();
    expect($finished)->toBe(0)
        ->and($dibatalkan->fresh()->stage)->toBe(Stage::Qc);

    $disimpan = Scenario::rawBooking([], Stage::Qc);
    DB::beginTransaction();
    $this->queue->advanceStage($disimpan, $kasir);
    expect($finished)->toBe(0);
    DB::commit();
    expect($finished)->toBe(1)
        ->and($disimpan->fresh()->stage)->toBe(Stage::Selesai);
});

// rollbackStage --------------------------------------------------------------------------------

it('Kasir memundurkan dari Selesai ke QC dengan alasan, mencatat log, dan mengirim event pengembalian (T-202, FR-07.3)', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking([], Stage::Selesai);
    Event::fake([BookingMarkedSelesai::class, BookingFinished::class, BookingRevertedFromSelesai::class]);

    $returned = $this->queue->rollbackStage($booking, '  QC tidak lolos, noda di kap  ', $kasir);

    expect($returned->stage)->toBe(Stage::Qc)
        ->and($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking))->toBe([['selesai', 'qc', $kasir->id, 'QC tidak lolos, noda di kap']]);

    Event::assertDispatchedTimes(BookingRevertedFromSelesai::class, 1);
    Event::assertDispatched(
        BookingRevertedFromSelesai::class,
        fn (BookingRevertedFromSelesai $event) => $event->booking->is($booking)
            && $event->actor->is($kasir)
            && $event->reason === 'QC tidak lolos, noda di kap',
    );
    Event::assertNotDispatched(BookingMarkedSelesai::class);
    Event::assertNotDispatched(BookingFinished::class);
});

it('mundur dari QC, Dikerjakan, dan Diambil tidak mengirim event pengembalian', function () {
    $kasir = Scenario::kasir();
    Event::fake([BookingRevertedFromSelesai::class]);

    $fromQc = Scenario::rawBooking([], Stage::Qc);
    $fromDikerjakan = Scenario::rawBooking([], Stage::Dikerjakan);
    $fromDiambil = Scenario::rawBooking([], Stage::Diambil);

    $this->queue->rollbackStage($fromQc, 'Salah tekan', $kasir);
    $this->queue->rollbackStage($fromDikerjakan, 'Salah tekan', $kasir);
    $this->queue->rollbackStage($fromDiambil, 'Pelanggan kembali', $kasir);

    expect($fromQc->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and($fromDikerjakan->fresh()->stage)->toBe(Stage::Menunggu)
        ->and($fromDiambil->fresh()->stage)->toBe(Stage::Selesai);
    Event::assertNotDispatched(BookingRevertedFromSelesai::class);
});

it('alasan mundur wajib terisi, dirapikan, dan paling banyak 255 karakter', function (string $reason, ?string $messagePart) {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking([], Stage::Qc);

    if ($messagePart === null) {
        $this->queue->rollbackStage($booking, $reason, $kasir);
        expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);

        return;
    }

    try {
        $this->queue->rollbackStage($booking, $reason, $kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('reason')
            ->and($e->errors()['reason'][0])->toContain($messagePart);
    }

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Scenario::logs($booking))->toBe([]);
})->with([
    'kosong' => ['', 'Tulis alasan'],
    'spasi saja' => ['   ', 'Tulis alasan'],
    'baris baru dan tab' => ["\n\t ", 'Tulis alasan'],
    'spasi non-breaking' => ["\u{00A0}\u{00A0}", 'Tulis alasan'],
    '256 karakter' => [str_repeat('a', 256), 'maksimal 255'],
    '255 karakter' => [str_repeat('a', 255), null],
]);

it('tidak bisa mundur dari Menunggu atau Batal', function (Stage $stage, string $messagePart) {
    $booking = Scenario::rawBooking([], $stage);

    expect(fn () => $this->queue->rollbackStage($booking, 'Alasan', Scenario::kasir()))
        ->toThrow(BookingRuleViolation::class, $messagePart);

    expect($booking->fresh()->stage)->toBe($stage)
        ->and(Scenario::logs($booking))->toBe([]);
})->with([
    'menunggu' => [Stage::Menunggu, 'Menunggu'],
    'batal' => [Stage::Batal, 'dibatalkan'],
]);

it('hanya Kasir yang boleh memundurkan tahap (Teknisi pemilik tugas pun ditolak)', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::rawBooking(['technician_id' => $teknisi->id], Stage::Qc);

    expect(fn () => $this->queue->rollbackStage($booking, 'Salah tekan', $teknisi))
        ->toThrow(StageTransitionNotAllowed::class, 'Hanya Kasir');

    expect($booking->fresh()->stage)->toBe(Stage::Qc);
});

it('mundur menolak tahap basi lewat expectedFrom', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::rawBooking([], Stage::Qc);

    expect(fn () => $this->queue->rollbackStage($booking, 'Salah tekan', $kasir, expectedFrom: Stage::Selesai))
        ->toThrow(BookingRuleViolation::class, 'sudah berubah menjadi');

    expect($booking->fresh()->stage)->toBe(Stage::Qc);
});

// isLate ---------------------------------------------------------------------------------------

it('isLate: tepat pada end_at belum terlambat, satu detik sesudahnya terlambat (FR-06.2)', function () {
    $booking = Scenario::rawBookingAt('2026-12-07 10:00', 60, [], Stage::Dikerjakan); // end 11:00

    expect($this->queue->isLate($booking, jakarta('2026-12-07 10:59:59')))->toBeFalse()
        ->and($this->queue->isLate($booking, jakarta('2026-12-07 11:00:00')))->toBeFalse()
        ->and($this->queue->isLate($booking, jakarta('2026-12-07 11:00:01')))->toBeTrue();
});

it('isLate hanya berlaku untuk Menunggu, Dikerjakan, dan QC', function (Stage $stage, bool $expected) {
    $booking = Scenario::rawBookingAt('2026-12-07 07:00', 60, [], $stage); // end 08:00, sekarang 09:00

    expect($this->queue->isLate($booking))->toBe($expected);
})->with([
    'menunggu' => [Stage::Menunggu, true],
    'dikerjakan' => [Stage::Dikerjakan, true],
    'qc' => [Stage::Qc, true],
    'selesai' => [Stage::Selesai, false],
    'diambil' => [Stage::Diambil, false],
    'batal' => [Stage::Batal, false],
]);

it('isLate memakai waktu sekarang bila $now tidak diberikan dan menerima zona waktu lain', function () {
    $booking = Scenario::rawBookingAt('2026-12-07 08:00', 60, [], Stage::Menunggu); // end 09:00

    // Sekarang tepat 09:00 Jakarta: belum terlambat.
    expect($this->queue->isLate($booking))->toBeFalse();

    $this->travelTo(jakarta('2026-12-07 09:00:01'));
    expect($this->queue->isLate($booking))->toBeTrue();

    // 02:00 UTC = 09:00 Jakarta
    expect($this->queue->isLate($booking, CarbonImmutable::parse('2026-12-07 02:00:00', 'UTC')))->toBeFalse();
});
