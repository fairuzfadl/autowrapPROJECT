<?php

namespace App\Http\Presenters;

use App\Models\Holiday;
use App\Models\WorkArea;
use App\Support\IndonesianDate;

/**
 * Bentuk pengaturan usaha untuk layar S19: pilihan jam, hari tutup, tanggal libur, dan area kerja. Atribut `upcoming_bookings`
 * dan `deactivation_block` pada area dipasang WorkAreaService::list().
 */
final class SettingsPresenter
{
    /**
     * Pilihan jam tiap 30 menit untuk <select>: nilai "08:00" (format Service), label "08.00" (gaya jam Indonesia).
     *
     * @return array<string, string>
     */
    public static function timeOptions(): array
    {
        $options = [];

        for ($minutes = 0; $minutes < 24 * 60; $minutes += 30) {
            $options[sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60)] = sprintf('%02d.%02d', intdiv($minutes, 60), $minutes % 60);
        }

        return $options;
    }

    /**
     * Hari untuk kotak centang hari tutup, Senin lebih dulu. Kunci memakai nomor Service (0 = Minggu).
     *
     * @return array<int, string>
     */
    public static function weekdays(): array
    {
        return array_combine([1, 2, 3, 4, 5, 6, 0], array_map(IndonesianDate::weekdayName(...), [1, 2, 3, 4, 5, 6, 0]));
    }

    /**
     * @return array{id: int, date: string, label: string, note: string|null}
     */
    public static function holiday(Holiday $holiday): array
    {
        return [
            'id' => $holiday->id,
            'date' => $holiday->date->toDateString(),
            'label' => IndonesianDate::dateWithWeekday($holiday->date),
            'note' => $holiday->note !== null && trim($holiday->note) !== '' ? $holiday->note : null,
        ];
    }

    /**
     * @return array{id: int, name: string, active: bool, upcoming: int, block: string|null}
     */
    public static function area(WorkArea $area): array
    {
        return [
            'id' => $area->id,
            'name' => $area->name,
            'active' => $area->is_active,
            'upcoming' => (int) $area->getAttribute('upcoming_bookings'),
            'block' => $area->getAttribute('deactivation_block'),
        ];
    }
}
