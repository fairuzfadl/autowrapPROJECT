<?php

use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\BookingService;
use App\Services\CalendarService;
use App\Support\BusinessSettings;
use App\Support\CalendarView;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-410: CalendarService (rel slot per area kerja untuk S9, FR-05)
|--------------------------------------------------------------------------
| Senin 7 Des 2026 pukul 08.00 adalah waktu tes; jam kerja 08.00-21.00 (26 slot).
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 08:00:00'));
    Scenario::businessHours();
    $this->calendar = app(CalendarService::class);
    $this->kasir = Scenario::kasir();
    $this->pemilik = Scenario::pemilik();
    $this->a1 = Scenario::area('A1');
});

/**
 * Pesanan mentah di $area dengan slot yang sungguh dipegang (seperti BookingService, tanpa aturan jam kerja).
 */
function calendarRawBooking(WorkArea $area, string $start, int $minutes = 60, Stage $stage = Stage::Menunggu): Booking
{
    $booking = Scenario::rawBookingAt($start, $minutes, ['work_area_id' => $area->id], $stage);

    foreach (TimeHelper::slotsBetween($booking->start_at, $booking->end_at) as $slot) {
        BookingSlot::query()->create([
            'booking_id' => $booking->id,
            'work_area_id' => $area->id,
            'slot_start' => $slot,
        ]);
    }

    return $booking;
}

/**
 * Rel satu area pada satu tanggal.
 *
 * @return array<string, mixed>
 */
function calendarRail(CalendarView $view, string $date, string $area = 'A1'): array
{
    foreach ($view->day($date)['areas'] as $rail) {
        if ($rail['name'] === $area) {
            return $rail;
        }
    }

    throw new RuntimeException('Rel area '.$area.' tidak ada pada '.$date);
}

/**
 * Jam (H:i) slot yang terisi pada sebuah rel.
 *
 * @param  array<string, mixed>  $rail
 * @return list<string>
 */
function calendarBusyTimes(array $rail): array
{
    return array_column(array_filter($rail['slots'], static fn (array $slot): bool => $slot['status'] === CalendarView::SLOT_BUSY), 'time');
}

function calendarActor(string $name): User
{
    return match ($name) {
        'teknisi' => Scenario::teknisi(),
        'kasir nonaktif' => User::factory()->kasir()->inactive()->create(),
        'pemilik nonaktif' => User::factory()->pemilik()->inactive()->create(),
    };
}

/**
 * @return list<string>
 */
function calendarErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function calendarQueryCount(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

// Hak akses ---------------------------------------------------------------------------------------

it('Kasir dan Pemilik aktif dapat melihat kalender', function () {
    expect($this->calendar->day('2026-12-08', $this->kasir)->from)->toBe('2026-12-08')
        ->and($this->calendar->week('2026-12-08', $this->pemilik)->from)->toBe('2026-12-07')
        ->and($this->calendar->range('2026-12-08', '2026-12-09', $this->kasir)->to)->toBe('2026-12-09');
});

it('menolak Teknisi dan pengguna nonaktif', function (string $who) {
    $actor = calendarActor($who);

    expect(fn () => $this->calendar->day('2026-12-08', $actor))
        ->toThrow(AuthorizationException::class, 'Kalender hanya dapat dilihat Kasir dan Pemilik.')
        ->and(fn () => $this->calendar->week('2026-12-08', $actor))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $this->calendar->range('2026-12-08', '2026-12-09', $actor))
        ->toThrow(AuthorizationException::class);
})->with(['teknisi', 'kasir nonaktif', 'pemilik nonaktif']);

// Hari kosong -------------------------------------------------------------------------------------

it('hari kosong memuat satu rel per area aktif dengan 26 slot kosong dari jam buka sampai tutup', function () {
    $a2 = Scenario::area('A2');
    Scenario::area('A3', active: false);

    $view = $this->calendar->day('2026-12-08', $this->kasir);
    $day = $view->days[0];

    expect($view->from)->toBe('2026-12-08')
        ->and($view->to)->toBe('2026-12-08')
        ->and($view->title)->toBe('Selasa, 8 Des 2026')
        ->and($view->areas)->toBe([
            ['id' => $this->a1->id, 'name' => 'A1', 'is_active' => true],
            ['id' => $a2->id, 'name' => 'A2', 'is_active' => true],
        ])
        ->and($day['date'])->toBe('2026-12-08')
        ->and($day['weekday'])->toBe('Sel')
        ->and($day['label'])->toBe('Selasa, 8 Des 2026')
        ->and($day['is_closed'])->toBeFalse()
        ->and($day['closed_reason'])->toBeNull()
        ->and($day['open_time'])->toBe('08:00')
        ->and($day['close_time'])->toBe('21:00')
        ->and($day['times'])->toHaveCount(26)
        ->and($day['times'][0])->toBe('08:00')
        ->and($day['times'][25])->toBe('20:30')
        ->and($day['areas'])->toHaveCount(2)
        ->and($day['booking_count'])->toBe(0)
        ->and($day['occupied_slots'])->toBe(0)
        ->and($day['total_slots'])->toBe(52)
        ->and($day['occupancy_percent'])->toBe(0);

    foreach ($day['areas'] as $rail) {
        expect($rail['slots'])->toHaveCount(26)
            ->and($rail['blocks'])->toBe([])
            ->and($rail['free_slots'])->toBe(26)
            ->and(array_unique(array_column($rail['slots'], 'status')))->toBe([CalendarView::SLOT_FREE])
            ->and($rail['slots'][0])->toBe([
                'time' => '08:00', 'start_at' => '2026-12-08 08:00:00', 'status' => 'kosong',
                'booking_id' => null, 'is_past' => false, 'outside_hours' => false,
            ]);
    }
});

it('tanpa area aktif kalender tetap sah dan kosong', function () {
    $this->a1->update(['is_active' => false]);

    $view = $this->calendar->day('2026-12-08', $this->kasir);

    expect($view->areas)->toBe([])
        ->and($view->days[0]['areas'])->toBe([])
        ->and($view->days[0]['total_slots'])->toBe(0)
        ->and($view->days[0]['occupancy_percent'])->toBe(0);
});

it('jam buka dan tutup mengikuti pengaturan', function () {
    app(BusinessSettings::class)->set('open_time', '09:00');
    app(BusinessSettings::class)->set('close_time', '18:00');

    $day = $this->calendar->day('2026-12-08', $this->kasir)->days[0];

    expect($day['times'])->toHaveCount(18)
        ->and($day['times'][0])->toBe('09:00')
        ->and($day['times'][17])->toBe('17:30')
        ->and($day['open_time'])->toBe('09:00')
        ->and($day['close_time'])->toBe('18:00');
});

// Pesanan -----------------------------------------------------------------------------------------

it('pesanan memegang slotnya dan tampil sebagai blok lengkap dengan datanya', function () {
    $service = Scenario::service(60, '250000.00', 'Poles Body');
    $booking = Scenario::booking($service, '2026-12-08 10:00');
    $teknisi = Scenario::teknisi(['name' => 'Budi Teknisi']);
    $booking->update(['technician_id' => $teknisi->id]);
    $booking->load(['vehicle', 'customer', 'service']);

    $view = $this->calendar->day('2026-12-08', $this->kasir);
    $rail = calendarRail($view, '2026-12-08');

    expect(calendarBusyTimes($rail))->toBe(['10:00', '10:30'])
        ->and($rail['slots'][4])->toMatchArray(['time' => '10:00', 'status' => 'terisi', 'booking_id' => $booking->id])
        ->and($rail['slots'][5])->toMatchArray(['time' => '10:30', 'status' => 'terisi', 'booking_id' => $booking->id])
        ->and($rail['slots'][3]['status'])->toBe('kosong')
        ->and($rail['slots'][6]['status'])->toBe('kosong')
        ->and($rail['blocks'])->toBe([[
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'plate_number' => $booking->vehicle->plate_number,
            'car_model' => $booking->vehicle->car_model,
            'customer_name' => $booking->customer->name,
            'service_name' => $booking->service->name,
            'stage' => 'menunggu',
            'stage_label' => 'Menunggu',
            'is_late' => false,
            'technician_id' => $teknisi->id,
            'technician_name' => 'Budi Teknisi',
            'start_at' => '2026-12-08 10:00:00',
            'end_at' => '2026-12-08 11:00:00',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'time_label' => '10.00-11.00',
            'slot_index' => 4,
            'slot_span' => 2,
        ]])
        ->and($rail['occupied_slots'])->toBe(2)
        ->and($rail['free_slots'])->toBe(24)
        ->and($rail['occupancy_percent'])->toBe(8)
        ->and($view->days[0]['booking_count'])->toBe(1)
        ->and($view->bookingCount())->toBe(1);
});

it('pesanan tanpa teknisi membawa teknisi kosong', function () {
    Scenario::booking(Scenario::service(), '2026-12-08 10:00');

    $block = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08')['blocks'][0];

    expect($block['technician_id'])->toBeNull()
        ->and($block['technician_name'])->toBeNull();
});

it('dua pesanan bersamaan menempati area berbeda dan masing-masing slotnya terisi', function () {
    $a2 = Scenario::area('A2');
    $first = Scenario::booking(Scenario::service(), '2026-12-08 10:00');
    $second = Scenario::booking(Scenario::service(), '2026-12-08 10:00');

    $view = $this->calendar->day('2026-12-08', $this->kasir);

    expect(array_column(calendarRail($view, '2026-12-08', 'A1')['blocks'], 'booking_id'))->toBe([$first->id])
        ->and(array_column(calendarRail($view, '2026-12-08', 'A2')['blocks'], 'booking_id'))->toBe([$second->id])
        ->and($first->fresh()->work_area_id)->toBe($this->a1->id)
        ->and($second->fresh()->work_area_id)->toBe($a2->id)
        ->and($view->days[0]['booking_count'])->toBe(2)
        ->and($view->days[0]['occupied_slots'])->toBe(4)
        ->and($view->days[0]['total_slots'])->toBe(52)
        ->and($view->days[0]['occupancy_percent'])->toBe(8);
});

it('blok pada satu rel urut jam mulai dan tiap pesanan hanya satu blok', function () {
    $late = calendarRawBooking($this->a1, '2026-12-08 14:00');
    $early = calendarRawBooking($this->a1, '2026-12-08 09:00', 90);

    $blocks = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08')['blocks'];

    expect(array_column($blocks, 'booking_id'))->toBe([$early->id, $late->id])
        ->and(array_column($blocks, 'slot_index'))->toBe([2, 12])
        ->and(array_column($blocks, 'slot_span'))->toBe([3, 2]);
});

it('durasi yang bukan kelipatan 30 menit memegang slot yang dibulatkan ke atas', function () {
    $booking = Scenario::booking(Scenario::service(45), '2026-12-08 10:00');

    $rail = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08');

    expect(calendarBusyTimes($rail))->toBe(['10:00', '10:30'])
        ->and($rail['blocks'][0]['time_label'])->toBe('10.00-10.45')
        ->and($rail['blocks'][0]['slot_span'])->toBe(2)
        ->and($rail['blocks'][0]['booking_id'])->toBe($booking->id);
});

it('layanan tiga jam memegang enam slot', function () {
    Scenario::booking(Scenario::service(180), '2026-12-08 13:00');

    $rail = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08');

    expect(calendarBusyTimes($rail))->toBe(['13:00', '13:30', '14:00', '14:30', '15:00', '15:30'])
        ->and($rail['blocks'][0]['slot_span'])->toBe(6)
        ->and($rail['occupancy_percent'])->toBe(23);
});

it('pesanan yang berakhir tepat pada jam tutup masih berada di dalam jam kerja', function () {
    calendarRawBooking($this->a1, '2026-12-08 20:00');

    $rail = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08');

    expect(calendarBusyTimes($rail))->toBe(['20:00', '20:30'])
        ->and(array_unique(array_column($rail['slots'], 'outside_hours')))->toBe([false])
        ->and($rail['slots'])->toHaveCount(26);
});

it('rel 50 persen terisi dibulatkan benar', function () {
    calendarRawBooking($this->a1, '2026-12-08 08:00', 390);

    $rail = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08');

    expect($rail['occupied_slots'])->toBe(13)
        ->and($rail['occupancy_percent'])->toBe(50);
});

it('pembatalan membebaskan slot dan pesanan hilang dari kalender', function () {
    $booking = Scenario::booking(Scenario::service(), '2026-12-08 10:00');

    expect(calendarBusyTimes(calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08')))->toBe(['10:00', '10:30']);

    app(BookingService::class)->cancel($booking, 'Pelanggan batal', $this->kasir);

    $rail = calendarRail($this->calendar->day('2026-12-08', $this->kasir), '2026-12-08');

    expect(calendarBusyTimes($rail))->toBe([])
        ->and($rail['blocks'])->toBe([])
        ->and($booking->fresh()->stage)->toBe(Stage::Batal);
});

it('pesanan tampil hanya pada tanggalnya sendiri', function () {
    $service = Scenario::service();
    $tuesday = Scenario::booking($service, '2026-12-08 10:00');
    $thursday = Scenario::booking($service, '2026-12-10 15:00');

    $view = $this->calendar->week('2026-12-08', $this->kasir);

    expect(array_column(calendarRail($view, '2026-12-08')['blocks'], 'booking_id'))->toBe([$tuesday->id])
        ->and(array_column(calendarRail($view, '2026-12-10')['blocks'], 'booking_id'))->toBe([$thursday->id])
        ->and(calendarRail($view, '2026-12-09')['blocks'])->toBe([])
        ->and($view->bookingCount())->toBe(2);
});

// Terlambat dan lewat -----------------------------------------------------------------------------

it('pesanan terbuka yang lewat dari jam selesai ditandai Terlambat, tepat pada jam selesai belum', function () {
    $booking = Scenario::booking(Scenario::service(), '2026-12-07 10:00');

    $this->travelTo(jakarta('2026-12-07 11:00:00'));
    $atEnd = calendarRail($this->calendar->day('2026-12-07', $this->kasir), '2026-12-07')['blocks'][0]['is_late'];

    $this->travelTo(jakarta('2026-12-07 11:00:01'));
    $after = calendarRail($this->calendar->day('2026-12-07', $this->kasir), '2026-12-07')['blocks'][0]['is_late'];

    $booking->update(['stage' => Stage::Selesai]);
    $done = calendarRail($this->calendar->day('2026-12-07', $this->kasir), '2026-12-07')['blocks'][0];

    expect($atEnd)->toBeFalse()
        ->and($after)->toBeTrue()
        ->and($done['is_late'])->toBeFalse()
        ->and($done['stage_label'])->toBe('Selesai');
});

it('slot yang jam mulainya sudah tercapai ditandai lewat, termasuk tepat pada jam sekarang', function () {
    $this->travelTo(jakarta('2026-12-07 10:30:00'));

    $rail = calendarRail($this->calendar->day('2026-12-07', $this->kasir), '2026-12-07');
    $past = array_column(array_filter($rail['slots'], static fn (array $slot): bool => $slot['is_past']), 'time');

    expect($past)->toBe(['08:00', '08:30', '09:00', '09:30', '10:00', '10:30'])
        ->and($rail['slots'][7]['time'])->toBe('11:30')
        ->and($rail['slots'][7]['is_past'])->toBeFalse();
});

it('hari yang sudah lewat seluruhnya lewat dan hari ini ditandai', function () {
    $view = $this->calendar->week('2026-12-07', $this->kasir);

    $monday = $view->day('2026-12-07');
    $tuesday = $view->day('2026-12-08');

    expect($monday['is_today'])->toBeTrue()
        ->and($monday['is_past'])->toBeFalse()
        ->and($tuesday['is_today'])->toBeFalse();

    $this->travelTo(jakarta('2026-12-09 09:00:00'));
    $later = $this->calendar->week('2026-12-07', $this->kasir);

    expect($later->day('2026-12-07')['is_past'])->toBeTrue()
        ->and(array_unique(array_column(calendarRail($later, '2026-12-07')['slots'], 'is_past')))->toBe([true])
        ->and($later->day('2026-12-09')['is_today'])->toBeTrue()
        ->and($later->day('2026-12-10')['is_past'])->toBeFalse()
        ->and(array_unique(array_column(calendarRail($later, '2026-12-10')['slots'], 'is_past')))->toBe([false]);
});

// Hari tutup dan di luar jam ----------------------------------------------------------------------

it('hari tutup mingguan ditandai tutup tanpa slot', function () {
    app(BusinessSettings::class)->set('closed_weekdays', [0]);

    $view = $this->calendar->day('2026-12-13', $this->kasir);
    $day = $view->days[0];

    expect($day['is_closed'])->toBeTrue()
        ->and($day['closed_reason'])->toBe('Tutup setiap hari Minggu')
        ->and($day['open_time'])->toBeNull()
        ->and($day['close_time'])->toBeNull()
        ->and($day['times'])->toBe([])
        ->and($day['areas'])->toHaveCount(1)
        ->and($day['areas'][0]['slots'])->toBe([])
        ->and($day['total_slots'])->toBe(0);
});

it('tanggal libur ditandai tutup dengan catatannya, dan tanpa catatan cukup Libur', function () {
    Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);
    Holiday::query()->create(['date' => '2026-12-26', 'note' => null]);

    $view = $this->calendar->range('2026-12-24', '2026-12-27', $this->kasir);

    expect($view->day('2026-12-24')['is_closed'])->toBeFalse()
        ->and($view->day('2026-12-25')['closed_reason'])->toBe('Libur: Natal')
        ->and($view->day('2026-12-26')['closed_reason'])->toBe('Libur')
        ->and($view->day('2026-12-27')['is_closed'])->toBeFalse()
        ->and($view->day('2026-12-25')['times'])->toBe([]);
});

it('tanggal libur yang jatuh pada hari tutup mingguan menampilkan alasan libur', function () {
    app(BusinessSettings::class)->set('closed_weekdays', [0]);
    Holiday::query()->create(['date' => '2026-12-13', 'note' => 'Cuti bersama']);

    expect($this->calendar->day('2026-12-13', $this->kasir)->days[0]['closed_reason'])->toBe('Libur: Cuti bersama');
});

it('pesanan pada hari yang kini tutup tetap tampil dan relnya hanya selebar pesanannya', function () {
    $booking = calendarRawBooking($this->a1, '2026-12-13 10:00');
    app(BusinessSettings::class)->set('closed_weekdays', [0]);

    $day = $this->calendar->day('2026-12-13', $this->kasir)->days[0];
    $rail = $day['areas'][0];

    expect($day['is_closed'])->toBeTrue()
        ->and($day['times'])->toBe(['10:00', '10:30'])
        ->and(array_column($rail['slots'], 'outside_hours'))->toBe([true, true])
        ->and(calendarBusyTimes($rail))->toBe(['10:00', '10:30'])
        ->and($rail['blocks'][0]['booking_id'])->toBe($booking->id)
        ->and($rail['occupancy_percent'])->toBe(100);
});

it('pesanan sebelum jam buka dan sesudah jam tutup memperluas rel dan ditandai di luar jam', function () {
    $early = calendarRawBooking($this->a1, '2026-12-08 07:00');
    $late = calendarRawBooking($this->a1, '2026-12-08 21:00');

    $day = $this->calendar->day('2026-12-08', $this->kasir)->days[0];
    $rail = $day['areas'][0];
    $outside = array_column(array_filter($rail['slots'], static fn (array $slot): bool => $slot['outside_hours']), 'time');

    expect($day['times'][0])->toBe('07:00')
        ->and($day['times'][count($day['times']) - 1])->toBe('21:30')
        ->and($day['times'])->toHaveCount(30)
        ->and($day['open_time'])->toBe('08:00')
        ->and($day['close_time'])->toBe('21:00')
        ->and($outside)->toBe(['07:00', '07:30', '21:00', '21:30'])
        ->and(array_column($rail['blocks'], 'booking_id'))->toBe([$early->id, $late->id])
        ->and($rail['blocks'][0]['slot_index'])->toBe(0)
        ->and($rail['blocks'][1]['slot_index'])->toBe(28);
});

it('semua area pada hari yang sama memakai jam rel yang sama', function () {
    $a2 = Scenario::area('A2');
    calendarRawBooking($a2, '2026-12-08 07:00');

    $day = $this->calendar->day('2026-12-08', $this->kasir)->days[0];

    expect($day['times'][0])->toBe('07:00')
        ->and(array_column($day['areas'][0]['slots'], 'time'))->toBe($day['times'])
        ->and(array_column($day['areas'][1]['slots'], 'time'))->toBe($day['times'])
        ->and($day['areas'][0]['occupied_slots'])->toBe(0)
        ->and($day['areas'][1]['occupied_slots'])->toBe(2);
});

// Area nonaktif -----------------------------------------------------------------------------------

it('area nonaktif tampil hanya bila masih punya pesanan pada rentang', function () {
    $a2 = Scenario::area('A2', active: false);

    expect($this->calendar->day('2026-12-08', $this->kasir)->areas)->toHaveCount(1);

    $booking = calendarRawBooking($a2, '2026-12-08 10:00');
    $view = $this->calendar->week('2026-12-07', $this->kasir);

    expect(array_column($view->areas, 'name'))->toBe(['A1', 'A2'])
        ->and($view->areas[1]['is_active'])->toBeFalse()
        ->and(calendarRail($view, '2026-12-08', 'A2')['blocks'][0]['booking_id'])->toBe($booking->id)
        ->and($this->calendar->day('2026-12-09', $this->kasir)->areas)->toHaveCount(1);
});

// Rentang -----------------------------------------------------------------------------------------

it('pekan selalu Senin sampai Minggu yang memuat tanggal itu', function (string $date, string $from, string $to) {
    $view = $this->calendar->week($date, $this->kasir);

    expect($view->from)->toBe($from)
        ->and($view->to)->toBe($to)
        ->and($view->days)->toHaveCount(7)
        ->and(array_column($view->days, 'weekday'))->toBe(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']);
})->with([
    'Senin' => ['2026-12-07', '2026-12-07', '2026-12-13'],
    'Rabu' => ['2026-12-09', '2026-12-07', '2026-12-13'],
    'Minggu masih pekan yang sama' => ['2026-12-13', '2026-12-07', '2026-12-13'],
    'melintasi bulan' => ['2026-12-02', '2026-11-30', '2026-12-06'],
    'melintasi tahun' => ['2026-12-31', '2026-12-28', '2027-01-03'],
]);

it('judul menyebut satu hari atau rentang tanggal', function () {
    expect($this->calendar->day('2026-12-07', $this->kasir)->title)->toBe('Senin, 7 Des 2026')
        ->and($this->calendar->week('2026-12-07', $this->kasir)->title)->toBe('7 Des 2026 s.d. 13 Des 2026')
        ->and($this->calendar->range('2026-12-30', '2027-01-02', $this->kasir)->title)->toBe('30 Des 2026 s.d. 2 Jan 2027');
});

it('rentang paling lama 31 hari dan tidak boleh terbalik', function () {
    expect($this->calendar->range('2026-12-01', '2026-12-31', $this->kasir)->days)->toHaveCount(31)
        ->and($this->calendar->range('2026-12-08', '2026-12-08', $this->kasir)->days)->toHaveCount(1)
        ->and(calendarErrorKeys(fn () => $this->calendar->range('2026-12-01', '2027-01-01', $this->kasir)))->toBe(['to'])
        ->and(calendarErrorKeys(fn () => $this->calendar->range('2026-12-09', '2026-12-08', $this->kasir)))->toBe(['to']);
});

it('rentang menolak tanggal tidak sah pada ujung yang salah', function () {
    expect(calendarErrorKeys(fn () => $this->calendar->range('bukan', '2026-12-08', $this->kasir)))->toBe(['from'])
        ->and(calendarErrorKeys(fn () => $this->calendar->range('2026-12-08', '2026-02-31', $this->kasir)))->toBe(['to'])
        ->and(calendarErrorKeys(fn () => $this->calendar->range('', '', $this->kasir)))->toBe(['from', 'to']);
});

it('menolak tanggal yang bukan tanggal nyata', function (string $date) {
    expect(calendarErrorKeys(fn () => $this->calendar->day($date, $this->kasir)))->toBe(['date'])
        ->and(calendarErrorKeys(fn () => $this->calendar->week($date, $this->kasir)))->toBe(['date']);
})->with(['2026-02-31', '2026-13-01', 'besok', '2026-1-5', '', '08-12-2026', '2026-12-08 10:00', '1999-12-31', '2101-01-01']);

it('tanggal Carbon dari zona lain dibaca menurut waktu Jakarta', function () {
    // 20:00 UTC 7 Des = 03:00 WIB 8 Des.
    $view = $this->calendar->day(CarbonImmutable::parse('2026-12-07 20:00:00', 'UTC'), $this->kasir);

    expect($view->from)->toBe('2026-12-08')
        ->and($this->calendar->day(' 2026-12-08 ', $this->kasir)->from)->toBe('2026-12-08');
});

it('hasil dapat dicari per tanggal dan diserialisasi ke JSON', function () {
    Scenario::booking(Scenario::service(), '2026-12-08 10:00');

    $view = $this->calendar->week('2026-12-07', $this->kasir);
    $array = $view->toArray();

    expect($view->day('2026-12-08')['date'])->toBe('2026-12-08')
        ->and($view->day('2030-01-01'))->toBeNull()
        ->and(json_encode($array))->toBeString()
        ->and($array['booking_count'])->toBe(1)
        ->and($array['from'])->toBe('2026-12-07')
        ->and($array['generated_at'])->toBe('2026-12-07 08:00:00')
        ->and($array['days'])->toHaveCount(7);
});

// Kinerja -----------------------------------------------------------------------------------------

it('jumlah kueri tetap berapa pun banyaknya pesanan, area, dan hari', function () {
    $service = Scenario::service();
    Scenario::booking($service, '2026-12-08 10:00');
    $this->calendar->week('2026-12-07', $this->kasir); // menghangatkan cache pengaturan

    $daySmall = calendarQueryCount(fn () => $this->calendar->day('2026-12-08', $this->kasir));
    $weekSmall = calendarQueryCount(fn () => $this->calendar->week('2026-12-07', $this->kasir));
    $rangeSmall = calendarQueryCount(fn () => $this->calendar->range('2026-12-01', '2026-12-31', $this->kasir));

    foreach (['A2', 'A3', 'A4'] as $name) {
        Scenario::area($name);
    }
    for ($i = 0; $i < 20; $i++) {
        Scenario::booking($service, sprintf('2026-12-%02d %02d:00', 8 + ($i % 5), 8 + intdiv($i, 5) * 2));
    }
    Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);

    $dayLarge = calendarQueryCount(fn () => $this->calendar->day('2026-12-08', $this->kasir));
    $weekLarge = calendarQueryCount(fn () => $this->calendar->week('2026-12-07', $this->kasir));
    $rangeLarge = calendarQueryCount(fn () => $this->calendar->range('2026-12-01', '2026-12-31', $this->kasir));

    expect($dayLarge)->toBe($daySmall)
        ->and($weekLarge)->toBe($weekSmall)
        ->and($rangeLarge)->toBe($rangeSmall)
        ->and($daySmall)->toBeLessThanOrEqual(3)
        ->and($weekSmall)->toBeLessThanOrEqual(3)
        ->and($rangeSmall)->toBeLessThanOrEqual(3);
});

it('kalender sepakat dengan penegak kapasitas: slot terisi sama persis dengan baris booking_slots', function () {
    $areas = [$this->a1, Scenario::area('A2'), Scenario::area('A3')];
    $service = Scenario::service(90);
    foreach (['2026-12-08 09:00', '2026-12-08 09:00', '2026-12-08 09:30', '2026-12-09 14:00'] as $start) {
        Scenario::booking($service, $start);
    }

    $view = $this->calendar->week('2026-12-07', $this->kasir);

    foreach (['2026-12-08', '2026-12-09'] as $date) {
        foreach ($areas as $area) {
            $stored = BookingSlot::query()
                ->where('work_area_id', $area->id)
                ->whereDate('slot_start', $date)
                ->orderBy('slot_start')
                ->get()
                ->map(fn (BookingSlot $slot): string => $slot->slot_start->format('H:i'))
                ->all();

            expect(calendarBusyTimes(calendarRail($view, $date, $area->name)))->toBe($stored, $area->name.' '.$date);
        }
    }

    expect($view->bookingCount())->toBe(4);
});
