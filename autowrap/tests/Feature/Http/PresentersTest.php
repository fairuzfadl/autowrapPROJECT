<?php

use App\Enums\PhotoType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\StageTransitionNotAllowed;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\QueueRowPresenter;
use App\Http\Presenters\StageActions;
use App\Http\Presenters\StatusTimeline;
use App\Models\Booking;
use App\Models\BookingStageLog;
use App\Models\User;
use App\Services\BookingService;
use App\Services\QueueService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Presenter dan aturan tampilan sprint S2
|--------------------------------------------------------------------------
|
| StageActions hanya CERMIN aturan Service (tombol yang tidak berlaku tidak ditawarkan). Tes kesetaraan di bawah
| menjalankan Service sungguhan pada setiap tahap supaya cermin itu tidak diam-diam menyimpang dari aturannya.
|
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
});

// --- Pembantu ---------------------------------------------------------------------------------------------------

/** Pesanan mentah dengan plat unik (plat kendaraan unik di basis data), jam tetap 10.00 hari ini. */
function presenterBooking(Stage $stage, ?User $technician = null): Booking
{
    static $sequence = 0;
    $sequence++;

    return HttpScenario::booking('2026-12-07 10:00', $stage, $technician, sprintf('D %04d ZZ', $sequence));
}

// --- StageActions -------------------------------------------------------------------------------------------

it('label tombol utama menulis akibatnya per tahap', function () {
    expect(StageActions::advanceLabel(Stage::Menunggu))->toBe('Mulai kerjakan')
        ->and(StageActions::advanceLabel(Stage::Dikerjakan))->toBe('Tandai QC')
        ->and(StageActions::advanceLabel(Stage::Qc))->toBe('Tandai Selesai')
        ->and(StageActions::advanceLabel(Stage::Selesai))->toBe('Tandai Diambil')
        ->and(StageActions::advanceLabel(Stage::Diambil))->toBeNull()
        ->and(StageActions::advanceLabel(Stage::Batal))->toBeNull();
});

it('setiap aksi yang tidak berlaku punya alasan tertulis, yang berlaku tidak', function () {
    $problems = [];

    foreach (Stage::cases() as $stage) {
        $flags = [
            'assign' => StageActions::canAssign($stage),
            'reschedule' => StageActions::canReschedule($stage),
            'area' => StageActions::canMoveArea($stage),
            'rollback' => StageActions::canRollback($stage),
            'cancel' => StageActions::canCancel($stage),
        ];

        foreach ($flags as $action => $allowed) {
            $reason = StageActions::blockedReason($action, $stage);

            if ($allowed && $reason !== null) {
                $problems[] = "$action pada {$stage->value} tersedia tetapi punya alasan";
            }

            if (! $allowed && ($reason === null || $reason === '')) {
                $problems[] = "$action pada {$stage->value} tidak tersedia tetapi tanpa alasan";
            }
        }
    }

    expect($problems)->toBe([])
        ->and(StageActions::blockedReason('tidak-dikenal', Stage::Menunggu))->toBeNull();
});

it('alasan mundur dibedakan: Menunggu belum punya tahap sebelumnya, Batal tidak bisa dimundurkan', function () {
    expect(StageActions::blockedReason('rollback', Stage::Menunggu))->toBe('Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.')
        ->and(StageActions::blockedReason('rollback', Stage::Batal))->toBe('Pesanan yang dibatalkan tidak dapat dimundurkan.');
});

it('peringatan foto sesudah hanya untuk Teknisi menuju QC dan Kasir menuju Selesai, dan hanya bila fotonya belum ada', function () {
    $warns = [];
    foreach ([Role::Kasir, Role::Teknisi, Role::Pemilik] as $role) {
        foreach (Stage::cases() as $stage) {
            if (StageActions::warnsAboutAfterPhoto($stage, $role, hasAfterPhoto: false)) {
                $warns[] = $role->value.':'.$stage->value;
            }

            expect(StageActions::warnsAboutAfterPhoto($stage, $role, hasAfterPhoto: true))->toBeFalse();
        }
    }

    expect($warns)->toBe(['kasir:qc', 'teknisi:dikerjakan']);
});

it('pertanyaan peringatan menyebut tahap tujuannya', function () {
    expect(StageActions::afterPhotoQuestion(Stage::Dikerjakan))->toBe('Foto sesudah belum diunggah. Tetap tandai QC?')
        ->and(StageActions::afterPhotoQuestion(Stage::Qc))->toBe('Foto sesudah belum diunggah. Tetap tandai Selesai?');
});

it('tombol dan tindakan yang ditawarkan sama dengan aturan Service pada setiap tahap', function (Stage $stage) {
    $kasir = Scenario::kasir();
    $queue = app(QueueService::class);
    $bookings = app(BookingService::class);
    $fresh = fn (): Booking => presenterBooking($stage);

    $allowed = function (Closure $action): bool {
        try {
            $action();

            return true;
        } catch (BookingRuleViolation) {
            return false;
        }
    };

    $service = [
        'maju' => $allowed(fn () => $queue->advanceStage($fresh(), $kasir)),
        'mundur' => $allowed(fn () => $queue->rollbackStage($fresh(), 'Uji', $kasir)),
        'tugaskan' => $allowed(fn () => $queue->assignTechnician($fresh(), null, $kasir)),
        'area' => $allowed(function () use ($bookings, $fresh, $kasir) {
            $booking = $fresh();

            return $bookings->moveArea($booking, (int) $booking->work_area_id, $kasir);
        }),
        'jam' => $allowed(fn () => $bookings->reschedule($fresh(), jakarta('2026-12-08 10:00'), $kasir)),
        'batal' => $allowed(fn () => $bookings->cancel($fresh(), 'Uji', $kasir)),
    ];

    $mirror = [
        'maju' => StageActions::advanceLabel($stage) !== null,
        'mundur' => StageActions::canRollback($stage),
        'tugaskan' => StageActions::canAssign($stage),
        'area' => StageActions::canMoveArea($stage),
        'jam' => StageActions::canReschedule($stage),
        'batal' => StageActions::canCancel($stage),
    ];

    expect($mirror)->toBe($service);
})->with(Stage::cases());

it('tombol tahap di papan Kasir dan di Tugas saya Teknisi sama dengan yang diizinkan Service', function (Stage $stage) {
    $kasir = Scenario::kasir();
    $teknisi = Scenario::teknisi();
    $queue = app(QueueService::class);
    $advanceButton = 'name="action" value="advance"';
    $booking = presenterBooking($stage, $teknisi);

    $this->actingAs($kasir);
    $boardHasButton = str_contains($this->get('/kasir/antrean')->getContent(), $advanceButton);

    $this->actingAs($teknisi);
    $tasksHaveButton = str_contains($this->get('/teknisi/tugas')->getContent(), $advanceButton);

    $kasirCan = true;
    try {
        $queue->advanceStage($booking, $kasir);
    } catch (BookingRuleViolation) {
        $kasirCan = false;
    }

    $teknisiCan = true;
    try {
        $queue->advanceStage(presenterBooking($stage, $teknisi), $teknisi);
    } catch (BookingRuleViolation|StageTransitionNotAllowed) {
        $teknisiCan = false;
    }

    expect(['papan Kasir' => $boardHasButton, 'Tugas saya' => $tasksHaveButton])
        ->toBe(['papan Kasir' => $kasirCan, 'Tugas saya' => $teknisiCan]);
})->with(Stage::cases());

// --- LocalTime --------------------------------------------------------------------------------------------------

it('LocalTime selalu Asia/Jakarta, jam bertitik, hari bahasa Indonesia', function () {
    $utc = CarbonImmutable::parse('2026-12-07 01:30:00', 'UTC'); // 08.30 WIB

    expect(LocalTime::clock($utc))->toBe('08.30')
        ->and(LocalTime::range($utc, $utc->addMinutes(90)))->toBe('08.30-10.00')
        ->and(LocalTime::dayShort($utc))->toBe('Sen, 7 Des')
        ->and(LocalTime::dayLong($utc))->toBe('Sen, 7 Des 2026')
        ->and(LocalTime::at($utc)->timezoneName)->toBe('Asia/Jakarta');
});

it('LocalTime melewati tengah malam UTC dengan benar dan now() mengikuti jam tes', function () {
    $lateEvening = CarbonImmutable::parse('2026-12-07 18:30:00', 'UTC'); // 01.30 WIB hari berikutnya

    expect(LocalTime::clock($lateEvening))->toBe('01.30')
        ->and(LocalTime::dayShort($lateEvening))->toBe('Sel, 8 Des')
        ->and(LocalTime::clock(LocalTime::now()))->toBe('08.30');
});

// --- StatusTimeline ---------------------------------------------------------------------------------------------

/** @return array<string, array{state: string, time: ?string, note: ?string}> */
function timelineFor(Booking $booking): array
{
    $logs = BookingStageLog::query()->where('booking_id', $booking->id)->orderBy('changed_at')->orderBy('id')->get();

    return collect(StatusTimeline::steps($booking->fresh(), $logs))
        ->mapWithKeys(fn (array $step): array => [$step['key'] => ['state' => $step['state'], 'time' => $step['time'], 'note' => $step['note']]])
        ->all();
}

it('linimasa: yang lewat selesai berjam, yang berjalan bertanda, yang akan datang kosong', function () {
    Scenario::area('A1');
    $kasir = Scenario::kasir();
    $booking = Scenario::booking(Scenario::service(60), '2026-12-07 12:00'); // dibuat 08.30
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    app(QueueService::class)->advanceStage($booking, $kasir);

    expect(timelineFor($booking))->toBe([
        'menunggu' => ['state' => 'done', 'time' => '08.30', 'note' => null],
        'dikerjakan' => ['state' => 'current', 'time' => '09.00', 'note' => 'Sedang berlangsung'],
        'qc' => ['state' => 'upcoming', 'time' => null, 'note' => null],
        'selesai' => ['state' => 'upcoming', 'time' => null, 'note' => null],
        'diambil' => ['state' => 'upcoming', 'time' => null, 'note' => null],
    ]);
});

it('linimasa: pesanan yang pernah dimundurkan memakai jam MASUK TERAKHIR dan tidak menampilkan tahap yang belum dicapai', function () {
    Scenario::area('A1');
    $kasir = Scenario::kasir();
    $queue = app(QueueService::class);
    $booking = Scenario::booking(Scenario::service(60), '2026-12-07 12:00');

    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $queue->advanceStage($booking, $kasir);
    $this->travelTo(jakarta('2026-12-07 09:30:00'));
    $queue->advanceStage($booking->fresh(), $kasir);
    $this->travelTo(jakarta('2026-12-07 09:45:00'));
    $queue->rollbackStage($booking->fresh(), 'QC tidak lolos', $kasir);

    $steps = timelineFor($booking);

    expect($steps['dikerjakan'])->toBe(['state' => 'current', 'time' => '09.45', 'note' => 'Sedang berlangsung'])
        ->and($steps['qc'])->toBe(['state' => 'upcoming', 'time' => null, 'note' => null]);
});

it('linimasa: Selesai bertuliskan siap diambil, Diambil menuntaskan semuanya, Batal tidak punya langkah berjalan', function () {
    $selesai = presenterBooking(Stage::Selesai);
    expect(timelineFor($selesai)['selesai']['note'])->toBe('Siap diambil')
        ->and(timelineFor($selesai)['diambil']['state'])->toBe('upcoming');

    $diambil = presenterBooking(Stage::Diambil);
    expect(collect(timelineFor($diambil))->pluck('state')->unique()->all())->toBe(['done']);

    $batal = presenterBooking(Stage::Batal);
    expect(collect(timelineFor($batal))->pluck('state')->unique()->all())->toBe(['upcoming']);
});

it('linimasa: pesanan mentah tanpa riwayat memakai jam dibuat untuk Menunggu', function () {
    $booking = presenterBooking(Stage::Dikerjakan);

    expect(timelineFor($booking)['menunggu'])->toBe(['state' => 'done', 'time' => '08.30', 'note' => null])
        ->and(timelineFor($booking)['dikerjakan']['time'])->toBeNull();
});

// --- QueueRowPresenter -------------------------------------------------------------------------------------------

it('baris papan membawa semua yang dibutuhkan tampilan, menu, dan dialog', function () {
    $teknisi = Scenario::teknisi(['name' => 'Agus Santoso']);
    $booking = HttpScenario::booking('2026-12-07 07:00', Stage::Dikerjakan, $teknisi, 'D 2222 BB');
    $this->actingAs(Scenario::kasir());

    $rows = (new QueueRowPresenter)->rows(app(QueueService::class)->todayBoard());
    $row = $rows[0];

    expect($rows)->toHaveCount(1)
        ->and($row)->toMatchArray([
            'id' => $booking->id,
            'code' => $booking->booking_code,
            'plate' => 'D 2222 BB',
            'start' => '07.00',
            'end' => '08.00',
            'technician' => 'Agus Santoso',
            'technician_short' => 'Agus',
            'stage' => 'dikerjakan',
            'stage_label' => 'Dikerjakan',
            'late' => true,
            'advance_label' => 'Tandai QC',
            'warn_after_photo' => false,
        ])
        ->and($row['ctx'])->toMatchArray([
            'id' => $booking->id,
            'plate' => 'D 2222 BB',
            'canAssign' => true,
            'canReschedule' => false,
            'canMoveArea' => true,
            'canRollback' => true,
            'canCancel' => false,
            'rollbackTo' => 'Menunggu',
            'rollbackFromSelesai' => false,
            'afterPhotoQuestion' => 'Foto sesudah belum diunggah. Tetap tandai QC?',
        ])
        ->and($row['ctx']['urls'])->toBe([
            'stage' => route('bookings.stage', $booking),
            'technician' => route('bookings.technician', $booking),
            'cancel' => route('bookings.cancel', $booking),
            'detail' => route('kasir.pesanan.show', $booking),
            'invoice' => route('kasir.nota.show', $booking),
            'reschedule' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'ubah-jam']),
            'area' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'pindah-area']),
        ]);
});

it('peringatan foto sesudah di baris papan mengikuti pelaku dan ada tidaknya foto', function () {
    $booking = presenterBooking(Stage::Qc);
    $this->actingAs(Scenario::kasir());

    $row = (new QueueRowPresenter)->rows(app(QueueService::class)->todayBoard())[0];
    expect($row['warn_after_photo'])->toBeTrue();

    HttpScenario::photo($booking, PhotoType::Sesudah);
    $row = (new QueueRowPresenter)->rows(app(QueueService::class)->todayBoard())[0];
    expect($row['warn_after_photo'])->toBeFalse();
});
