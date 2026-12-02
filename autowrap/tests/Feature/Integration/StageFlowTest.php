<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Events\BookingFinished;
use App\Events\BookingMarkedSelesai;
use App\Events\BookingRevertedFromSelesai;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\StageTransitionNotAllowed;
use App\Services\BookingService;
use App\Services\PhotoService;
use App\Services\QueueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-214: integrasi alur tahap (UC-12), sisi sprint S2
|--------------------------------------------------------------------------
|
| Pesanan online sungguhan (BookingService) bergerak melewati seluruh tahap lewat QueueService,
| dengan peran, foto, papan, ringkasan, riwayat, dan event yang dipakai sprint S3/S4.
| Listener asli dipasang (bukan Event::fake) agar waktu pengiriman event ikut teruji:
|  - BookingMarkedSelesai / BookingRevertedFromSelesai sinkron, di dalam transaksi
|  - BookingFinished setelah commit
|
*/

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(jakarta('2026-12-07 08:30:00')); // Senin
    Scenario::businessHours();
    $this->queue = app(QueueService::class);
    $this->photos = app(PhotoService::class);
});

it('UC-12: pesanan online dari Menunggu sampai Diambil, termasuk mundur dari Selesai; 7 log berurutan dan event tepat sekali per perpindahan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $kasir = Scenario::kasir();
    $teknisi = Scenario::teknisi();
    $teknisiLain = Scenario::teknisi();
    $pemilik = Scenario::pemilik();

    $seen = ['marked' => [], 'finished' => [], 'reverted' => []];
    Event::listen(BookingMarkedSelesai::class, function (BookingMarkedSelesai $event) use (&$seen) {
        $seen['marked'][] = [$event->booking->stage, $event->actor->id];
    });
    Event::listen(BookingFinished::class, function (BookingFinished $event) use (&$seen) {
        $seen['finished'][] = [$event->booking->stage, $event->actor->id];
    });
    Event::listen(BookingRevertedFromSelesai::class, function (BookingRevertedFromSelesai $event) use (&$seen) {
        $seen['reverted'][] = [$event->booking->stage, $event->actor->id, $event->reason];
    });

    // 08:30 pelanggan memesan online untuk 10:00-11:00 (tanpa Kasir, jadi changed_by kosong).
    $booking = Scenario::booking($service, '2026-12-07 10:00');
    expect($booking->stage)->toBe(Stage::Menunggu);

    // 08:40 Kasir menugaskan teknisi dan mengunggah foto sebelum.
    $this->travelTo(jakarta('2026-12-07 08:40:00'));
    $this->queue->assignTechnician($booking, $teknisi->id, $kasir);
    $this->photos->upload($booking, UploadedFile::fake()->image('sebelum.jpg', 800, 600), PhotoType::Sebelum, $kasir);

    $task = $this->queue->tasksFor($teknisi)->sole();
    expect($task->id)->toBe($booking->id)
        ->and($task->has_before_photo)->toBeTrue()
        ->and($task->has_after_photo)->toBeFalse()
        ->and($task->is_late)->toBeFalse()
        ->and($this->queue->tasksFor($teknisiLain))->toHaveCount(0)
        ->and($this->queue->stageCounts())->toBe([
            'menunggu' => 1, 'dikerjakan' => 0, 'qc' => 0, 'selesai' => 0, 'diambil' => 0, 'late' => 0, 'total' => 1,
        ]);

    // TC-04: teknisi lain dan Pemilik tidak boleh memajukan pesanan ini.
    expect(fn () => $this->queue->advanceStage($booking, $teknisiLain))
        ->toThrow(StageTransitionNotAllowed::class, 'bukan tugas Anda');
    expect(fn () => $this->queue->advanceStage($booking, $pemilik))
        ->toThrow(StageTransitionNotAllowed::class, 'Pemilik tidak dapat');
    expect($booking->fresh()->stage)->toBe(Stage::Menunggu);

    // 10:05 teknisi memulai pengerjaan.
    $this->travelTo(jakarta('2026-12-07 10:05:00'));
    $this->queue->advanceStage($booking, $teknisi, Stage::Menunggu);
    expect($booking->stage)->toBe(Stage::Dikerjakan)
        ->and($this->queue->isLate($booking))->toBeFalse();

    // 11:10 jam selesai (11:00) terlewati: Terlambat di papan dan ringkasan.
    $this->travelTo(jakarta('2026-12-07 11:10:00'));
    $board = $this->queue->todayBoard();
    expect($this->queue->isLate($booking))->toBeTrue()
        ->and($board->sole()->is_late)->toBeTrue()
        ->and($board->sole()->customer)->not->toBeNull()
        ->and($this->queue->stageCounts()['late'])->toBe(1)
        ->and($this->queue->stageCounts()['dikerjakan'])->toBe(1);

    // 11:20 teknisi menyerahkan ke QC; 11:22 teknisi tidak boleh menandai Selesai (TC-05).
    $this->travelTo(jakarta('2026-12-07 11:20:00'));
    $this->queue->advanceStage($booking, $teknisi);
    $this->travelTo(jakarta('2026-12-07 11:22:00'));
    expect(fn () => $this->queue->advanceStage($booking, $teknisi))
        ->toThrow(StageTransitionNotAllowed::class, 'Teknisi hanya dapat memajukan sampai tahap QC');
    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and($seen['marked'])->toBe([])
        ->and($seen['finished'])->toBe([]);

    // 11:25 teknisi mengunggah foto sesudah: kartu tugasnya tidak lagi menandai foto kurang.
    $this->travelTo(jakarta('2026-12-07 11:25:00'));
    $this->photos->upload($booking, UploadedFile::fake()->image('sesudah.jpg', 800, 600), PhotoType::Sesudah, $teknisi);
    $task = $this->queue->tasksFor($teknisi)->sole();
    expect($this->photos->hasPhoto($booking, PhotoType::Sesudah))->toBeTrue()
        ->and($task->has_before_photo)->toBeTrue()
        ->and($task->has_after_photo)->toBeTrue();

    // 11:30 Kasir menandai Selesai: dua event dikirim tepat sekali; tidak lagi Terlambat.
    $this->travelTo(jakarta('2026-12-07 11:30:00'));
    $this->queue->advanceStage($booking, $kasir, Stage::Qc);
    expect($booking->stage)->toBe(Stage::Selesai)
        ->and($seen['marked'])->toBe([[Stage::Selesai, $kasir->id]])
        ->and($seen['finished'])->toBe([[Stage::Selesai, $kasir->id]])
        ->and($seen['reverted'])->toBe([])
        ->and($this->queue->isLate($booking))->toBeFalse()
        ->and($this->queue->stageCounts())->toMatchArray(['selesai' => 1, 'qc' => 0, 'late' => 0, 'total' => 1]);

    // 11:40 Kasir memundurkan ke QC dengan alasan; hanya Kasir yang boleh; alasan wajib.
    $this->travelTo(jakarta('2026-12-07 11:40:00'));
    expect(fn () => $this->queue->rollbackStage($booking, 'Coba mundur', $teknisi))
        ->toThrow(StageTransitionNotAllowed::class, 'Hanya Kasir');
    expect(fn () => $this->queue->rollbackStage($booking, '   ', $kasir))
        ->toThrow(ValidationException::class);
    expect($booking->fresh()->stage)->toBe(Stage::Selesai);

    $reason = 'Foto sesudah kurang jelas, perlu dipoles ulang';
    $this->queue->rollbackStage($booking, $reason, $kasir, Stage::Selesai);
    expect($booking->stage)->toBe(Stage::Qc)
        ->and($seen['reverted'])->toBe([[Stage::Qc, $kasir->id, $reason]])
        ->and($seen['marked'])->toHaveCount(1)
        ->and($seen['finished'])->toHaveCount(1)
        ->and($this->queue->isLate($booking))->toBeTrue() // kembali ke tahap terbuka dan jam selesai sudah lewat
        ->and($this->queue->stageCounts())->toMatchArray(['qc' => 1, 'late' => 1]);

    // 11:50 Selesai lagi: event Selesai kembali dikirim (untuk S3/S4 yang idempoten), tepat sekali lagi.
    $this->travelTo(jakarta('2026-12-07 11:50:00'));
    $this->queue->advanceStage($booking, $kasir);
    expect($seen['marked'])->toHaveCount(2)
        ->and($seen['finished'])->toHaveCount(2)
        ->and($seen['reverted'])->toHaveCount(1);

    // 12:00 pelanggan mengambil mobil: tahap terakhir, tanpa event Selesai tambahan.
    $this->travelTo(jakarta('2026-12-07 12:00:00'));
    $this->queue->advanceStage($booking, $kasir);
    expect($booking->stage)->toBe(Stage::Diambil)
        ->and($seen['marked'])->toHaveCount(2)
        ->and($seen['finished'])->toHaveCount(2)
        ->and($this->queue->todayBoard()->sole()->is_late)->toBeFalse()
        ->and($this->queue->stageCounts())->toMatchArray(['diambil' => 1, 'late' => 0, 'total' => 1]);

    expect(fn () => $this->queue->advanceStage($booking, $kasir))
        ->toThrow(BookingRuleViolation::class, 'sudah Diambil');

    // Tujuh log berurutan, pelaku dan alasan tercatat.
    expect(Scenario::logs($booking))->toBe([
        [null, 'menunggu', null, null],
        ['menunggu', 'dikerjakan', $teknisi->id, null],
        ['dikerjakan', 'qc', $teknisi->id, null],
        ['qc', 'selesai', $kasir->id, null],
        ['selesai', 'qc', $kasir->id, $reason],
        ['qc', 'selesai', $kasir->id, null],
        ['selesai', 'diambil', $kasir->id, null],
    ]);

    // Riwayat (FR-07.2): Kasir, Pemilik, dan teknisi pemilik tugas melihat semuanya, urut waktu.
    foreach ([$kasir, $pemilik, $teknisi] as $viewer) {
        $history = $this->queue->history($booking, $viewer);

        expect($history)->toHaveCount(7)
            ->and($history->map(fn ($log) => $log->changed_at->format('H:i'))->all())
            ->toBe(['08:30', '10:05', '11:20', '11:30', '11:40', '11:50', '12:00'])
            ->and($history->first()->changedBy)->toBeNull()
            ->and($history->last()->changedBy->id)->toBe($kasir->id);
    }

    expect(fn () => $this->queue->history($booking, $teknisiLain))
        ->toThrow(AuthorizationException::class, 'hanya dapat melihat riwayat');
});

it('UC-12: Kasir menjalankan pesanan tanpa teknisi dari Menunggu sampai Diambil dan tugas teknisi tetap kosong', function () {
    Scenario::area('A1');
    $service = Scenario::service(30);
    $kasir = Scenario::kasir();
    $teknisi = Scenario::teknisi();
    $booking = Scenario::booking($service, '2026-12-07 09:00');

    foreach ([Stage::Dikerjakan, Stage::Qc, Stage::Selesai, Stage::Diambil] as $stage) {
        $this->queue->advanceStage($booking, $kasir);

        expect($booking->stage)->toBe($stage);
    }

    expect($this->queue->tasksFor($teknisi))->toHaveCount(0)
        ->and(collect(Scenario::logs($booking))->pluck(1)->all())->toBe(['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil'])
        ->and($this->queue->history($booking, $kasir))->toHaveCount(5);
});

it('pesanan Batal tidak muncul di papan maupun ringkasan dan tidak dapat dimajukan', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $kasir = Scenario::kasir();
    $teknisi = Scenario::teknisi();

    $kept = Scenario::booking($service, '2026-12-07 10:00');
    $cancelled = Scenario::booking($service, '2026-12-07 13:00');
    $this->queue->assignTechnician($cancelled, $teknisi->id, $kasir);

    app(BookingService::class)->cancel($cancelled, 'Pelanggan batal lewat telepon', $kasir);

    expect($this->queue->todayBoard()->pluck('id')->all())->toBe([$kept->id])
        ->and($this->queue->stageCounts())->toMatchArray(['menunggu' => 1, 'total' => 1])
        ->and($this->queue->tasksFor($teknisi))->toHaveCount(0);

    expect(fn () => $this->queue->advanceStage($cancelled, $kasir))
        ->toThrow(BookingRuleViolation::class, 'dibatalkan');
    expect(fn () => $this->queue->assignTechnician($cancelled, null, $kasir))
        ->toThrow(BookingRuleViolation::class);
});
