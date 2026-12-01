<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Support\BusinessSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class BusinessSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'open_time' => '08:00',
            'close_time' => '21:00',
            'slot_minutes' => '30',
            'max_advance_days' => '30',
            // Nomor hari gaya Carbon (0 = Minggu ... 6 = Sabtu), dipisah koma. Kosong = buka setiap hari.
            'closed_weekdays' => '',
            'business_name' => '317 Autowrap',
            // TODO: ganti dengan alamat lengkap dari mitra (PM).
            'address' => 'Cimahi',
            // TODO: ganti dengan nomor WhatsApp resmi 317 Autowrap (format 62...).
            'whatsapp' => '6281200000000',
        ];

        foreach ($settings as $key => $value) {
            BusinessSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(BusinessSettings::CACHE_KEY);
    }
}
