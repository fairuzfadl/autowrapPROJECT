<?php

namespace Database\Seeders;

use App\Enums\CarSize;
use App\Models\Service;
use App\Models\ServicePrice;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Layanan, durasi, garansi, dan harga: harga contoh, ganti dengan data mitra (T-006).
     * Urutan harga: kecil, sedang, besar (SUV).
     */
    public function run(): void
    {
        $services = [
            [
                'name' => 'Cuci + Wax',
                'duration_minutes' => 60,
                'warranty_days' => 0,
                'reminder_interval_days' => null,
                'prices' => [85000, 100000, 120000],
            ],
            [
                'name' => 'Poles Body',
                'duration_minutes' => 180,
                'warranty_days' => 30,
                'reminder_interval_days' => 90,
                'prices' => [450000, 550000, 700000],
            ],
            [
                'name' => 'Coating Ceramic',
                'duration_minutes' => 360,
                'warranty_days' => 365,
                'reminder_interval_days' => 180,
                'prices' => [2500000, 3200000, 4000000],
            ],
            [
                'name' => 'Interior Detailing',
                'duration_minutes' => 120,
                'warranty_days' => 0,
                'reminder_interval_days' => null,
                'prices' => [350000, 450000, 550000],
            ],
            [
                'name' => 'Cuci Mesin',
                'duration_minutes' => 60,
                'warranty_days' => 0,
                'reminder_interval_days' => null,
                'prices' => [150000, 175000, 200000],
            ],
        ];

        $sizes = [CarSize::Kecil, CarSize::Sedang, CarSize::Besar];

        foreach ($services as $data) {
            $service = Service::query()->updateOrCreate(
                ['name' => $data['name']],
                [
                    'duration_minutes' => $data['duration_minutes'],
                    'warranty_days' => $data['warranty_days'],
                    'reminder_interval_days' => $data['reminder_interval_days'],
                    'is_active' => true,
                ],
            );

            foreach ($sizes as $i => $size) {
                ServicePrice::query()->updateOrCreate(
                    ['service_id' => $service->id, 'car_size' => $size->value],
                    ['price' => $data['prices'][$i]],
                );
            }
        }
    }
}
