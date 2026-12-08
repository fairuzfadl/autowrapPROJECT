<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\Stage;
use App\Models\User;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use App\Support\CalendarView;
use App\Support\IndonesianDate;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M3 Kalender per area kerja untuk layar S9 (FR-05.1, FR-05.2, UC-09): untuk satu hari, satu pekan, atau rentang
 * tanggal, kembalikan rel slot 30 menit tiap area kerja dengan status Kosong atau Terisi, plus blok pesanan
 * (plat, layanan, pelanggan, tahap, teknisi, Terlambat) untuk menggambar kartu yang membentang beberapa slot.
 * Kasir dan Pemilik; Teknisi hanya melihat tugasnya sendiri di S7.
 *
 * SUMBER DATA: tabel `booking_slots` (penegak kapasitas, UNIQUE area + slot) digabung dengan pesanannya. Pesanan
 * Batal sudah tidak punya slot, jadi tidak tampil dan slotnya kosong lagi. Tiga kueri tetap berapa pun jumlah hari,
 * area, dan pesanan: slot beserta pesanan, area kerja, tanggal libur; jam buka dan hari tutup mingguan dibaca dari
 * BusinessSettings yang di-cache.
 *
 * ISI RENTANG TIAP HARI:
 *  - Hari buka: slot dari jam buka sampai jam tutup (BusinessSettings). Hari tutup (hari tutup mingguan atau
 *    tanggal libur): `is_closed` true dengan `closed_reason`, tanpa slot.
 *  - Pesanan yang jatuh di luar jam sekarang (jam buka diubah kemudian, atau hari itu kini libur) TETAP tampil:
 *    rel hari itu diperluas sampai memuat semuanya dan slot di luar jam diberi `outside_hours` true. Kalender harus
 *    memuat seluruh pesanan hari itu (UC-09 langkah 4).
 *  - Area aktif selalu tampil. Area nonaktif tampil hanya bila masih punya pesanan pada rentang.
 *  - `is_past` pada slot memakai aturan AvailabilityService: slot yang jam mulainya sudah tercapai.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException  pelaku bukan Kasir atau Pemilik aktif (403)
 *  - ValidationException     tanggal tidak sah (kunci: date, from, to); rentang lebih dari 31 hari atau terbalik (kunci: to)
 */
class CalendarService
{
    public const MAX_RANGE_DAYS = 31;

    public const YEAR_MIN = 2000;

    public const YEAR_MAX = 2100;

    private const DENIED = 'Kalender hanya dapat dilihat Kasir dan Pemilik.';

    private const SLOT_MINUTES = TimeHelper::SLOT_MINUTES;

    public function __construct(
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Kalender satu hari. Tanggal boleh Carbon (dibaca menurut waktu Jakarta) atau teks "2026-12-07" yang ketat.
     *
     * @throws AuthorizationException pelaku bukan Kasir atau Pemilik
     * @throws ValidationException tanggal tidak sah (kunci: date)
     */
    public function day(CarbonInterface|string $date, User $actor): CalendarView
    {
        $this->authorize($actor);

        $day = $this->resolveDay($date, 'date');

        return $this->build($day, $day);
    }

    /**
     * Kalender satu pekan Senin sampai Minggu yang memuat tanggal itu.
     *
     * @throws AuthorizationException pelaku bukan Kasir atau Pemilik
     * @throws ValidationException tanggal tidak sah (kunci: date)
     */
    public function week(CarbonInterface|string $date, User $actor): CalendarView
    {
        $this->authorize($actor);

        $start = $this->resolveDay($date, 'date')->startOfWeek(CarbonInterface::MONDAY);

        return $this->build($start, $start->addDays(6));
    }

    /**
     * Kalender rentang tanggal (kedua ujung termasuk), paling lama 31 hari.
     *
     * @throws AuthorizationException pelaku bukan Kasir atau Pemilik
     * @throws ValidationException tanggal tidak sah (kunci: from, to), terbalik, atau lebih dari 31 hari (kunci: to)
     */
    public function range(CarbonInterface|string $from, CarbonInterface|string $to, User $actor): CalendarView
    {
        $this->authorize($actor);

        $errors = [];
        $first = $this->tryResolveDay($from, 'from', $errors);
        $last = $this->tryResolveDay($to, 'to', $errors);

        if ($errors === [] && $first !== null && $last !== null) {
            if ($last->lessThan($first)) {
                $errors['to'] = 'Tanggal akhir tidak boleh sebelum tanggal awal.';
            } elseif ((int) $first->diffInDays($last) + 1 > self::MAX_RANGE_DAYS) {
                $errors['to'] = 'Rentang kalender paling lama '.self::MAX_RANGE_DAYS.' hari.';
            }
        }

        if ($errors !== [] || $first === null || $last === null) {
            throw ValidationException::withMessages($errors);
        }

        return $this->build($first, $last);
    }

    private function build(CarbonImmutable $first, CarbonImmutable $last): CalendarView
    {
        $now = CarbonImmutable::now(TimeHelper::TIMEZONE);

        $rows = $this->slotRows($first, $last->addDay());
        $holidays = DB::table('holidays')
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->pluck('note', 'date');
        $areas = $this->visibleAreas($rows);

        /** @var array<string, array<int, list<object>>> $byDay tanggal => id area => baris slot */
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[substr((string) $row->slot_start, 0, 10)][(int) $row->work_area_id][] = $row;
        }

        $days = [];
        for ($cursor = $first; $cursor->lessThanOrEqualTo($last); $cursor = $cursor->addDay()) {
            $days[] = $this->buildDay($cursor, $byDay[$cursor->toDateString()] ?? [], $areas, $holidays, $now);
        }

        return new CalendarView(
            from: $first->toDateString(),
            to: $last->toDateString(),
            title: $first->equalTo($last)
                ? IndonesianDate::dateWithWeekday($first)
                : IndonesianDate::date($first).' s.d. '.IndonesianDate::date($last),
            areas: array_map(
                static fn (WorkArea $area): array => ['id' => (int) $area->id, 'name' => (string) $area->name, 'is_active' => (bool) $area->is_active],
                $areas,
            ),
            days: $days,
            generatedAt: $now,
        );
    }

    /**
     * Slot terpakai dalam [$from, $to) beserta data pesanan untuk kartu, urut area lalu waktu.
     *
     * @return Collection<int, object>
     */
    private function slotRows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('booking_slots as bs')
            ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
            ->join('vehicles as v', 'v.id', '=', 'b.vehicle_id')
            ->join('customers as c', 'c.id', '=', 'b.customer_id')
            ->join('services as s', 's.id', '=', 'b.service_id')
            ->leftJoin('users as u', 'u.id', '=', 'b.technician_id')
            ->where('bs.slot_start', '>=', $from->format('Y-m-d H:i:s'))
            ->where('bs.slot_start', '<', $to->format('Y-m-d H:i:s'))
            ->orderBy('bs.work_area_id')
            ->orderBy('bs.slot_start')
            ->get([
                'bs.work_area_id',
                'bs.slot_start',
                'bs.booking_id',
                'b.booking_code',
                'b.stage',
                'b.start_at',
                'b.end_at',
                'b.technician_id',
                'v.plate_number',
                'v.car_model',
                'c.name as customer_name',
                's.name as service_name',
                'u.name as technician_name',
            ]);
    }

    /**
     * Area yang tampil: semua area aktif (urut id) dan area nonaktif yang punya slot pada rentang.
     *
     * @param  Collection<int, object>  $rows
     * @return list<WorkArea>
     */
    private function visibleAreas(Collection $rows): array
    {
        $used = $rows->pluck('work_area_id')->map(static fn ($id): int => (int) $id)->unique()->all();

        return WorkArea::query()
            ->orderBy('id')
            ->get(['id', 'name', 'is_active'])
            ->filter(static fn (WorkArea $area): bool => $area->is_active || in_array((int) $area->id, $used, true))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, list<object>>  $rowsByArea
     * @param  list<WorkArea>  $areas
     * @param  Collection<string, string|null>  $holidays
     * @return array<string, mixed>
     */
    private function buildDay(CarbonImmutable $day, array $rowsByArea, array $areas, Collection $holidays, CarbonImmutable $now): array
    {
        $date = $day->toDateString();
        $closedReason = $this->closedReason($day, $holidays);
        $isClosed = $closedReason !== null;

        $open = $this->minuteOfDay($this->settings->openTime());
        $close = $this->minuteOfDay($this->settings->closeTime());

        // Jendela rel: jam buka sampai tutup pada hari buka, diperluas agar memuat setiap pesanan hari itu.
        $start = $isClosed ? null : intdiv($open, self::SLOT_MINUTES) * self::SLOT_MINUTES;
        $end = $isClosed ? null : (int) (ceil($close / self::SLOT_MINUTES) * self::SLOT_MINUTES);

        foreach ($rowsByArea as $areaRows) {
            foreach ($areaRows as $row) {
                $minute = $this->minuteOfDay(substr((string) $row->slot_start, 11, 5));
                $start = $start === null ? $minute : min($start, $minute);
                $end = $end === null ? $minute + self::SLOT_MINUTES : max($end, $minute + self::SLOT_MINUTES);
            }
        }

        $minutes = ($start === null || $end <= $start) ? [] : range($start, $end - self::SLOT_MINUTES, self::SLOT_MINUTES);
        $times = array_map(fn (int $minute): string => $this->clock($minute), $minutes);

        $dayStart = $day->startOfDay()->getTimestamp();
        $rails = [];
        $totalSlots = 0;
        $occupiedSlots = 0;
        $bookingCount = 0;

        foreach ($areas as $area) {
            $rail = $this->buildRail($area, $rowsByArea[(int) $area->id] ?? [], $date, $minutes, $times, $dayStart, $now, $isClosed, $open, $close);

            $totalSlots += count($rail['slots']);
            $occupiedSlots += $rail['occupied_slots'];
            $bookingCount += count($rail['blocks']);
            $rails[] = $rail;
        }

        return [
            'date' => $date,
            'weekday' => IndonesianDate::weekdayShort($day),
            'label' => IndonesianDate::dateWithWeekday($day),
            'is_today' => $day->isSameDay($now),
            'is_past' => $day->lessThan($now->startOfDay()),
            'is_closed' => $isClosed,
            'closed_reason' => $closedReason,
            'open_time' => $isClosed ? null : $this->clock($open),
            'close_time' => $isClosed ? null : $this->clock($close),
            'times' => $times,
            'areas' => $rails,
            'booking_count' => $bookingCount,
            'occupied_slots' => $occupiedSlots,
            'total_slots' => $totalSlots,
            'occupancy_percent' => $this->percent($occupiedSlots, $totalSlots),
        ];
    }

    /**
     * Satu rel area pada satu hari: slot (urut waktu) dan blok pesanan (urut jam mulai).
     *
     * @param  list<object>  $areaRows
     * @param  list<int>  $minutes
     * @param  list<string>  $times
     * @return array<string, mixed>
     */
    private function buildRail(
        WorkArea $area,
        array $areaRows,
        string $date,
        array $minutes,
        array $times,
        int $dayStart,
        CarbonImmutable $now,
        bool $isClosed,
        int $open,
        int $close,
    ): array {
        $occupant = [];
        foreach ($areaRows as $row) {
            $occupant[substr((string) $row->slot_start, 11, 5)] = $row;
        }

        $slots = [];
        $blocks = [];
        $blockIndex = [];
        $occupied = 0;
        $nowTimestamp = $now->getTimestamp();

        foreach ($times as $index => $time) {
            $row = $occupant[$time] ?? null;
            $minute = $minutes[$index];

            $slots[] = [
                'time' => $time,
                'start_at' => $date.' '.$time.':00',
                'status' => $row === null ? CalendarView::SLOT_FREE : CalendarView::SLOT_BUSY,
                'booking_id' => $row === null ? null : (int) $row->booking_id,
                'is_past' => $dayStart + $minute * 60 <= $nowTimestamp,
                'outside_hours' => $isClosed || $minute < $open || $minute >= $close,
            ];

            if ($row === null) {
                continue;
            }

            $occupied++;
            $bookingId = (int) $row->booking_id;

            if (! isset($blockIndex[$bookingId])) {
                $blockIndex[$bookingId] = count($blocks);
                $blocks[] = $this->block($row, $index, $now);
            }

            $blocks[$blockIndex[$bookingId]]['slot_span']++;
        }

        return [
            'area_id' => (int) $area->id,
            'name' => (string) $area->name,
            'is_active' => (bool) $area->is_active,
            'slots' => $slots,
            'blocks' => $blocks,
            'occupied_slots' => $occupied,
            'free_slots' => count($slots) - $occupied,
            'occupancy_percent' => $this->percent($occupied, count($slots)),
        ];
    }

    /**
     * Blok pesanan; `slot_span` dimulai 0 dan ditambah satu untuk setiap slot yang dipegang pesanan.
     *
     * @return array<string, mixed>
     */
    private function block(object $row, int $slotIndex, CarbonImmutable $now): array
    {
        $start = CarbonImmutable::parse((string) $row->start_at, TimeHelper::TIMEZONE);
        $end = CarbonImmutable::parse((string) $row->end_at, TimeHelper::TIMEZONE);
        $stage = Stage::tryFrom((string) $row->stage);

        return [
            'booking_id' => (int) $row->booking_id,
            'booking_code' => (string) $row->booking_code,
            'plate_number' => (string) $row->plate_number,
            'car_model' => $row->car_model === null ? null : (string) $row->car_model,
            'customer_name' => (string) $row->customer_name,
            'service_name' => (string) $row->service_name,
            'stage' => (string) $row->stage,
            'stage_label' => $stage?->label() ?? (string) $row->stage,
            'is_late' => $stage !== null && $stage->isOpen() && $now->greaterThan($end),
            'technician_id' => $row->technician_id === null ? null : (int) $row->technician_id,
            'technician_name' => $row->technician_name === null ? null : (string) $row->technician_name,
            'start_at' => $start->format('Y-m-d H:i:s'),
            'end_at' => $end->format('Y-m-d H:i:s'),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'time_label' => IndonesianDate::timeRange($start, $end),
            'slot_index' => $slotIndex,
            'slot_span' => 0,
        ];
    }

    /**
     * Alasan hari tutup: tanggal libur lebih dulu (lebih khusus), lalu hari tutup mingguan; null bila buka.
     *
     * @param  Collection<string, string|null>  $holidays
     */
    private function closedReason(CarbonImmutable $day, Collection $holidays): ?string
    {
        $date = $day->toDateString();

        if ($holidays->has($date)) {
            $note = trim((string) $holidays->get($date));

            return $note === '' ? 'Libur' : 'Libur: '.$note;
        }

        if (in_array($day->dayOfWeek, $this->settings->closedWeekdays(), true)) {
            return 'Tutup setiap hari '.IndonesianDate::weekdayName($day->dayOfWeek);
        }

        return null;
    }

    private function authorize(User $actor): void
    {
        if (! in_array($actor->role, [Role::Kasir, Role::Pemilik], true) || ! $actor->is_active) {
            throw new AuthorizationException(self::DENIED);
        }
    }

    /**
     * @param  array<string, string>  $errors  diisi bila tanggal tidak sah
     */
    private function tryResolveDay(CarbonInterface|string $date, string $key, array &$errors): ?CarbonImmutable
    {
        try {
            return $this->resolveDay($date, $key);
        } catch (ValidationException $e) {
            $errors[$key] = $e->errors()[$key][0];

            return null;
        }
    }

    /**
     * @throws ValidationException tanggal bukan "Y-m-d" yang nyata, atau tahunnya di luar rentang
     */
    private function resolveDay(CarbonInterface|string $date, string $key): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            $day = CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($date), $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $day = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, TimeHelper::TIMEZONE);
        } else {
            throw ValidationException::withMessages([
                $key => 'Tanggal kalender tidak valid. Gunakan format tahun-bulan-tanggal, contoh 2026-12-07.',
            ]);
        }

        if ($day->year < self::YEAR_MIN || $day->year > self::YEAR_MAX) {
            throw ValidationException::withMessages([
                $key => 'Tahun kalender harus antara '.self::YEAR_MIN.' dan '.self::YEAR_MAX.'.',
            ]);
        }

        return $day;
    }

    /** "08:30" -> 510 */
    private function minuteOfDay(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    /** 510 -> "08:30" */
    private function clock(int $minuteOfDay): string
    {
        return sprintf('%02d:%02d', intdiv($minuteOfDay, 60), $minuteOfDay % 60);
    }

    private function percent(int $part, int $whole): int
    {
        return $whole === 0 ? 0 : (int) round($part * 100 / $whole);
    }
}
