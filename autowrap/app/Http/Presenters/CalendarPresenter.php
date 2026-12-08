<?php

namespace App\Http\Presenters;

use App\Support\CalendarView;
use Carbon\CarbonImmutable;

/**
 * Bentuk jadwal S9 untuk Blade (FR-05.1, FR-05.2). Service mengembalikan rel per area (slot dan blok); layar menggambarnya
 * sebagai tabel: baris = slot 30 menit, kolom = area (tampilan hari), atau baris = area, kolom = hari (tampilan pekan).
 * Sel pesanan dibentuk dari slot yang berurutan milik pesanan yang sama (rowspan), bukan dari `slot_span`, jadi tabel selalu
 * rapi walaupun satu pesanan punya slot yang terputus.
 */
final class CalendarPresenter
{
    /**
     * Tampilan satu hari.
     *
     * @return array<string, mixed>
     */
    public static function day(CalendarView $view, CalendarState $state, CarbonImmutable $now, bool $linkBlocks): array
    {
        $day = $view->days[0];
        $ids = array_column($view->areas, 'id');
        $selected = in_array($state->area, $ids, true) ? $state->area : ($ids[0] ?? null);

        $cells = [];
        $areas = [];
        $late = 0;

        foreach ($day['areas'] as $rail) {
            $id = $rail['area_id'];
            $cells[$id] = self::railCells($rail, $linkBlocks);
            $late += count(array_filter($rail['blocks'], fn (array $block): bool => $block['is_late']));

            $areas[] = [
                'id' => $id,
                'name' => $rail['name'],
                'active' => $rail['is_active'],
                'selected' => $id === $selected,
                'url' => $state->withArea($id)->url(),
                'bookings' => count($rail['blocks']),
                'occupied' => $rail['occupied_slots'],
                'total' => count($rail['slots']),
            ];
        }

        $nowIndex = $day['is_today'] ? self::nowIndex($day['times'], $now) : null;
        $rows = [];

        foreach ($day['times'] as $index => $time) {
            $first = $day['areas'][0]['slots'][$index] ?? null;

            $rows[] = [
                'time' => $time,
                'label' => str_replace(':', '.', $time),
                'now' => $nowIndex === $index,
                'past' => $first['is_past'] ?? false,
                'outside' => $first['outside_hours'] ?? false,
                'cells' => array_map(fn (array $rail): array => $cells[$rail['area_id']][$index], $day['areas']),
            ];
        }

        return [
            'date' => $day['date'],
            'label' => $day['label'],
            'closed' => $day['is_closed'],
            'closedReason' => $day['closed_reason'],
            'hours' => $day['open_time'] === null ? null : str_replace(':', '.', $day['open_time']).'-'.str_replace(':', '.', $day['close_time']),
            'areas' => $areas,
            'rows' => $rows,
            'summary' => [
                'bookings' => $day['booking_count'],
                'occupied' => $day['occupied_slots'],
                'total' => $day['total_slots'],
                'percent' => $day['occupancy_percent'],
                'late' => $late,
            ],
        ];
    }

    /**
     * Tampilan satu pekan: ringkasan per area per hari, dengan potongan rel (satu petak per slot) sebagai gambar.
     *
     * @return array<string, mixed>
     */
    public static function week(CalendarView $view, CalendarState $state): array
    {
        $days = [];
        $areas = [];
        $total = ['bookings' => 0, 'occupied' => 0, 'total' => 0];

        foreach ($view->days as $day) {
            $date = CarbonImmutable::parse($day['date'], 'Asia/Jakarta');
            $reason = $day['closed_reason'];

            $days[] = [
                'date' => $day['date'],
                'weekday' => $day['weekday'],
                'short' => $date->locale('id')->isoFormat('D MMM'),
                'label' => $day['label'],
                'today' => $day['is_today'],
                'closed' => $day['is_closed'],
                'closedShort' => $reason === null ? null : (str_starts_with($reason, 'Libur') ? $reason : 'Tutup'),
                'bookings' => $day['booking_count'],
                'occupied' => $day['occupied_slots'],
                'total' => $day['total_slots'],
                'percent' => $day['occupancy_percent'],
                'url' => $state->inView(CalendarState::DAY)->onDate($day['date'])->url(),
            ];

            $total['bookings'] += $day['booking_count'];
            $total['occupied'] += $day['occupied_slots'];
            $total['total'] += $day['total_slots'];
        }

        foreach ($view->areas as $area) {
            $cells = [];

            foreach ($view->days as $day) {
                $rail = collect($day['areas'])->firstWhere('area_id', $area['id']);
                $slots = $rail['slots'] ?? [];

                $cells[] = [
                    'closed' => $day['is_closed'] && $slots === [],
                    'bookings' => count($rail['blocks'] ?? []),
                    'occupied' => $rail['occupied_slots'] ?? 0,
                    'total' => count($slots),
                    'bar' => array_map(
                        fn (array $slot): string => $slot['booking_id'] !== null ? 'terisi' : ($slot['outside_hours'] || $slot['is_past'] ? 'lewat' : 'kosong'),
                        $slots,
                    ),
                ];
            }

            $areas[] = ['id' => $area['id'], 'name' => $area['name'], 'active' => $area['is_active'], 'cells' => $cells];
        }

        $total['percent'] = $total['total'] === 0 ? 0 : (int) round($total['occupied'] * 100 / $total['total']);

        return ['days' => $days, 'areas' => $areas, 'summary' => $total];
    }

    /**
     * Sel tiap slot satu rel: kosong, awal blok pesanan (dengan jumlah slotnya), atau tertutup blok di atasnya.
     *
     * @param  array<string, mixed>  $rail
     * @return list<array<string, mixed>>
     */
    private static function railCells(array $rail, bool $linkBlocks): array
    {
        $blocks = [];

        foreach ($rail['blocks'] as $block) {
            $blocks[$block['booking_id']] ??= $block;
        }

        $cells = [];
        $previous = null;

        foreach ($rail['slots'] as $index => $slot) {
            $bookingId = $slot['booking_id'];

            if ($bookingId === null) {
                $cells[] = ['kind' => 'free', 'past' => $slot['is_past'], 'outside' => $slot['outside_hours']];
                $previous = null;

                continue;
            }

            if ($bookingId === $previous) {
                $cells[] = ['kind' => 'covered'];

                continue;
            }

            $span = 1;

            while (($rail['slots'][$index + $span]['booking_id'] ?? null) === $bookingId) {
                $span++;
            }

            $cells[] = ['kind' => 'block', 'span' => $span] + self::block($blocks[$bookingId], $linkBlocks);
            $previous = $bookingId;
        }

        return $cells;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function block(array $block, bool $link): array
    {
        return [
            'id' => $block['booking_id'],
            'code' => $block['booking_code'],
            'plate' => $block['plate_number'],
            'car' => $block['car_model'],
            'customer' => $block['customer_name'],
            'service' => $block['service_name'],
            'stage' => $block['stage'],
            'stageLabel' => $block['stage_label'],
            'late' => $block['is_late'],
            'technician' => $block['technician_name'],
            'time' => $block['time_label'],
            'done' => in_array($block['stage'], ['selesai', 'diambil'], true),
            'url' => $link ? route('kasir.pesanan.show', $block['booking_id']) : null,
        ];
    }

    /**
     * Indeks baris yang memuat jam sekarang, atau null bila sekarang di luar rentang baris.
     *
     * @param  list<string>  $times
     */
    private static function nowIndex(array $times, CarbonImmutable $now): ?int
    {
        $minute = $now->hour * 60 + $now->minute;

        foreach ($times as $index => $time) {
            [$hour, $min] = array_map('intval', explode(':', $time));
            $start = $hour * 60 + $min;

            if ($minute >= $start && $minute < $start + 30) {
                return $index;
            }
        }

        return null;
    }
}
