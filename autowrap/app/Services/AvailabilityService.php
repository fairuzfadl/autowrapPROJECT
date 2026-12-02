<?php

namespace App\Services;

use App\Enums\CarSize;
use App\Models\BookingSlot;
use App\Models\Service;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * M3 Penjadwalan Kapasitas: perhitungan jam kosong, area kerja first-fit, dan rekomendasi jam terdekat
 * (FR-02.1 s.d. FR-02.3, FR-03.2, FR-05).
 */
class AvailabilityService
{
    public function __construct(
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Daftar jam mulai untuk satu tanggal beserta status 'kosong' atau 'Penuh'.
     * Hanya memakai satu query `booking_slots` per hari (SDD 3.8).
     *
     * Jam yang membuat layanan selesai melewati jam tutup TIDAK ditampilkan (FR-02.3, TC-02).
     * Tanggal di masa lalu, lebih dari max_advance_days, atau hari tutup mengembalikan [].
     *
     * $excludeBookingId: abaikan slot milik pesanan itu (untuk mengubah jam pesanan yang sudah ada,
     * agar slotnya sendiri tidak dihitung "Penuh").
     *
     * @return list<array{time: string, start_at: string, end_at: string, status: string, available: bool, is_past: bool}>
     */
    public function getAvailableSlots(
        int|Service $service,
        CarSize|string $carSize,
        CarbonInterface|string $date,
        ?int $excludeBookingId = null,
    ): array {
        $serviceModel = $this->resolveService($service);
        $this->resolveCarSize($carSize);

        $day = $this->toLocalDay($date);
        $now = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE);
        $today = $now->startOfDay();
        $maxDay = $today->addDays($this->settings->maxAdvanceDays());

        if ($day->lessThan($today) || $day->greaterThan($maxDay) || $this->settings->isClosedDay($day)) {
            return [];
        }

        $durationMinutes = $serviceModel->duration_minutes;
        $slotsNeeded = TimeHelper::slotsNeeded($durationMinutes);
        $openAt = $this->settings->openAt($day);
        $closeAt = $this->settings->closeAt($day);
        $lastStart = $closeAt->subMinutes($durationMinutes);

        if ($lastStart->lessThan($openAt)) {
            return [];
        }

        $activeAreaIds = WorkArea::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        // Satu query untuk satu hari penuh (memanfaatkan indeks slot_start).
        $takenByArea = [];
        if ($activeAreaIds !== []) {
            $rows = BookingSlot::query()
                ->whereIn('work_area_id', $activeAreaIds)
                ->where('slot_start', '>=', $openAt->format('Y-m-d H:i:s'))
                ->where('slot_start', '<', $closeAt->format('Y-m-d H:i:s'))
                ->when($excludeBookingId !== null, fn ($q) => $q->where('booking_id', '!=', $excludeBookingId))
                ->get(['work_area_id', 'slot_start']);

            foreach ($rows as $row) {
                $slotKey = CarbonImmutable::instance($row->slot_start)
                    ->setTimezone(TimeHelper::TIMEZONE)
                    ->format('H:i');
                $takenByArea[$row->work_area_id][$slotKey] = true;
            }
        }

        $isToday = $day->equalTo($today);
        $result = [];
        $cursor = $openAt;

        while ($cursor->lessThanOrEqualTo($lastStart)) {
            $isPast = $isToday && $cursor->lessThanOrEqualTo($now);
            $free = false;

            if (! $isPast && $activeAreaIds !== []) {
                foreach ($activeAreaIds as $areaId) {
                    if ($this->allSlotsFreeForArea($takenByArea[$areaId] ?? [], $cursor, $slotsNeeded)) {
                        $free = true;
                        break;
                    }
                }
            }

            $endAt = $cursor->addMinutes($durationMinutes);

            $result[] = [
                'time' => $cursor->format('H:i'),
                'start_at' => $cursor->format('Y-m-d H:i:s'),
                'end_at' => $endAt->format('Y-m-d H:i:s'),
                'status' => $free ? 'kosong' : 'Penuh',
                'available' => $free,
                'is_past' => $isPast,
            ];

            $cursor = $cursor->addMinutes(TimeHelper::SLOT_MINUTES);
        }

        return $result;
    }

    /**
     * Cari area kerja aktif pertama (first-fit, urut ID) yang seluruh slot pada [$startAt, $endAt) kosong.
     * Opsional mengecualikan $excludeBookingId (berguna untuk reschedule/moveArea).
     */
    public function findFreeArea(
        CarbonInterface $startAt,
        CarbonInterface $endAt,
        ?int $excludeBookingId = null,
    ): ?WorkArea {
        return $this->freeAreas($startAt, $endAt, $excludeBookingId)->first();
    }

    /**
     * Semua area kerja aktif (urut ID) yang seluruh slot pada [$startAt, $endAt) kosong.
     * Opsional mengecualikan slot milik $excludeBookingId. Dipakai untuk memilih area saat
     * jadwal diubah (area semula diutamakan) dan untuk menawarkan pilihan "Pindah area".
     *
     * @return Collection<int, WorkArea>
     */
    public function freeAreas(
        CarbonInterface $startAt,
        CarbonInterface $endAt,
        ?int $excludeBookingId = null,
    ): Collection {
        $slots = TimeHelper::slotsBetween($startAt, $endAt);
        if ($slots === []) {
            return new Collection;
        }

        $slotStrings = array_map(
            static fn (CarbonImmutable $slot): string => $slot->format('Y-m-d H:i:s'),
            $slots,
        );

        $activeAreas = WorkArea::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($activeAreas->isEmpty()) {
            return $activeAreas;
        }

        $busyAreaIds = BookingSlot::query()
            ->whereIn('work_area_id', $activeAreas->pluck('id'))
            ->whereIn('slot_start', $slotStrings)
            ->when($excludeBookingId !== null, fn ($q) => $q->where('booking_id', '!=', $excludeBookingId))
            ->distinct()
            ->pluck('work_area_id')
            ->all();

        $busyLookup = array_flip($busyAreaIds);

        return $activeAreas
            ->reject(fn (WorkArea $area): bool => isset($busyLookup[$area->id]))
            ->values();
    }

    /**
     * Kembalikan hingga $n jam kosong terdekat pada tanggal yang sama dengan $wantedStart (SDD 3.8, FR-03.2).
     * $excludeBookingId: abaikan slot milik pesanan itu (saran jam saat mengubah jadwal pesanan).
     *
     * @return list<array{time: string, start_at: string, end_at: string, status: string, available: bool, is_past: bool}>
     */
    public function nearestSlots(
        int|Service $service,
        CarSize|string $carSize,
        CarbonInterface|string $wantedStart,
        int $n = 3,
        ?int $excludeBookingId = null,
    ): array {
        $wanted = $wantedStart instanceof CarbonInterface
            ? CarbonImmutable::instance($wantedStart)->setTimezone(TimeHelper::TIMEZONE)
            : CarbonImmutable::parse($wantedStart, TimeHelper::TIMEZONE);

        $available = array_values(array_filter(
            $this->getAvailableSlots($service, $carSize, $wanted, $excludeBookingId),
            static fn (array $slot): bool => $slot['available'],
        ));

        usort($available, static function (array $a, array $b) use ($wanted): int {
            $aTs = CarbonImmutable::parse($a['start_at'], TimeHelper::TIMEZONE)->getTimestamp();
            $bTs = CarbonImmutable::parse($b['start_at'], TimeHelper::TIMEZONE)->getTimestamp();
            $wantedTs = $wanted->getTimestamp();

            $diffA = abs($aTs - $wantedTs);
            $diffB = abs($bTs - $wantedTs);

            return $diffA !== $diffB ? $diffA <=> $diffB : $aTs <=> $bTs;
        });

        return array_slice($available, 0, max(0, $n));
    }

    /**
     * Cari 1 jam kosong terdekat pada hari-hari berikutnya (hingga max_advance_days) bila tanggal terpilih penuh
     * (04-UIUX-FLOW bagian 4 F1 langkah 3).
     *
     * @return array{date: string, time: string, start_at: string, end_at: string}|null
     */
    public function nextAvailableSlotAfter(
        int|Service $service,
        CarSize|string $carSize,
        CarbonInterface|string $fromDate,
    ): ?array {
        $serviceModel = $this->resolveService($service);
        $sizeEnum = $this->resolveCarSize($carSize);
        $startDay = $this->toLocalDay($fromDate);
        $maxDay = CarbonImmutable::instance(now())
            ->setTimezone(TimeHelper::TIMEZONE)
            ->startOfDay()
            ->addDays($this->settings->maxAdvanceDays());

        $cursor = $startDay->addDay();
        while ($cursor->lessThanOrEqualTo($maxDay)) {
            if (! $this->settings->isClosedDay($cursor)) {
                $slots = $this->getAvailableSlots($serviceModel, $sizeEnum, $cursor);
                foreach ($slots as $slot) {
                    if ($slot['available']) {
                        return [
                            'date' => $cursor->toDateString(),
                            'time' => $slot['time'],
                            'start_at' => $slot['start_at'],
                            'end_at' => $slot['end_at'],
                        ];
                    }
                }
            }
            $cursor = $cursor->addDay();
        }

        return null;
    }

    /**
     * @param  array<string, bool>  $areaTakenMap
     */
    private function allSlotsFreeForArea(array $areaTakenMap, CarbonImmutable $start, int $slotsNeeded): bool
    {
        $cursor = $start;
        for ($i = 0; $i < $slotsNeeded; $i++) {
            if (isset($areaTakenMap[$cursor->format('H:i')])) {
                return false;
            }
            $cursor = $cursor->addMinutes(TimeHelper::SLOT_MINUTES);
        }

        return true;
    }

    private function resolveService(int|Service $service): Service
    {
        if ($service instanceof Service) {
            return $service;
        }

        $model = Service::query()->where('is_active', true)->find($service);
        if ($model === null) {
            throw new InvalidArgumentException('Layanan tidak ditemukan atau tidak aktif.');
        }

        return $model;
    }

    private function resolveCarSize(CarSize|string $carSize): CarSize
    {
        if ($carSize instanceof CarSize) {
            return $carSize;
        }

        $enum = CarSize::tryFrom($carSize);
        if ($enum === null) {
            throw new InvalidArgumentException('Ukuran mobil tidak valid.');
        }

        return $enum;
    }

    private function toLocalDay(CarbonInterface|string $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        }

        return CarbonImmutable::parse($date, TimeHelper::TIMEZONE)->startOfDay();
    }
}
