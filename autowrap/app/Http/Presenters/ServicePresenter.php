<?php

namespace App\Http\Presenters;

use App\Enums\CarSize;
use App\Models\Service;

/**
 * Bentuk layanan untuk layar S17: baris daftar (harga per ukuran, durasi, garansi, pengingat) dan nilai awal formulir.
 * Harga tetap rupiah bulat (int); pemformatan uang dilakukan komponen <x-money>.
 */
final class ServicePresenter
{
    /**
     * @return array{
     *     id: int, name: string, active: bool, minutes: int, duration: string, prices: list<array{size: string, label: string, amount: int|null}>,
     *     warranty: string, reminder: string, materials: int
     * }
     */
    public static function row(Service $service): array
    {
        $prices = $service->priceMap();

        return [
            'id' => $service->id,
            'name' => $service->name,
            'active' => $service->is_active,
            'minutes' => $service->duration_minutes,
            'duration' => self::duration($service->duration_minutes),
            'prices' => array_map(static fn (CarSize $size): array => [
                'size' => $size->value,
                'label' => $size->label(),
                'amount' => $prices[$size->value] ?? null,
            ], CarSize::cases()),
            'warranty' => $service->warranty_days > 0 ? 'Garansi '.$service->warranty_days.' hari' : 'Tanpa garansi',
            'reminder' => $service->reminder_interval_days !== null ? 'Pengingat tiap '.$service->reminder_interval_days.' hari' : 'Tanpa pengingat',
            'materials' => $service->relationLoaded('materials') ? $service->materials->count() : 0,
        ];
    }

    /**
     * Nilai awal formulir. Layanan baru: durasi 1 jam, tanpa garansi, aktif. Takaran memakai bentuk isian ("2,5"), bukan tampilan.
     *
     * @return array{
     *     name: string, minutes: int, warranty_days: string, reminder_interval_days: string, is_active: bool,
     *     prices: array<string, string>, materials: list<array{material_id: string, qty: string}>
     * }
     */
    public static function form(?Service $service): array
    {
        if ($service === null) {
            return [
                'name' => '',
                'minutes' => 60,
                'warranty_days' => '0',
                'reminder_interval_days' => '',
                'is_active' => true,
                'prices' => ['kecil' => '', 'sedang' => '', 'besar' => ''],
                'materials' => [],
            ];
        }

        $prices = $service->priceMap();

        return [
            'name' => $service->name,
            'minutes' => $service->duration_minutes,
            'warranty_days' => (string) $service->warranty_days,
            'reminder_interval_days' => $service->reminder_interval_days === null ? '' : (string) $service->reminder_interval_days,
            'is_active' => $service->is_active,
            'prices' => array_map(
                static fn (CarSize $size): string => isset($prices[$size->value]) ? (string) $prices[$size->value] : '',
                array_column(CarSize::cases(), null, 'value'),
            ),
            'materials' => $service->materials->map(static fn ($material): array => [
                'material_id' => (string) $material->id,
                'qty' => StockPresenter::plain($material->pivot->qty_per_service),
            ])->values()->all(),
        ];
    }

    /**
     * Pilihan durasi tiap 30 menit (satu slot) sampai 12 jam. Durasi layanan yang bukan kelipatan 30 tetap ditawarkan
     * agar layanan lama bisa dibuka tanpa mengubah nilainya diam-diam.
     *
     * @return array<int, string>
     */
    public static function durationOptions(int $current): array
    {
        $minutes = range(30, 720, 30);

        if ($current >= 30 && $current <= 720 && $current % 30 !== 0) {
            $minutes[] = $current;
            sort($minutes);
        }

        return array_combine($minutes, array_map(self::duration(...), $minutes));
    }

    /** 90 menjadi "1 jam 30 menit"; 45 menjadi "45 menit"; 120 menjadi "2 jam". */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => $rest.' menit',
            $rest === 0 => $hours.' jam',
            default => $hours.' jam '.$rest.' menit',
        };
    }
}
