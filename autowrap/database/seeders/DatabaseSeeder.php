<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Data demo S0. Semua seeder idempoten (aman dijalankan ulang tanpa menggandakan baris).
     */
    public function run(): void
    {
        $this->call([
            BusinessSettingSeeder::class,
            WorkAreaSeeder::class,
            UserSeeder::class,
            ServiceSeeder::class,
            MaterialSeeder::class,
            CustomerSeeder::class,
        ]);
    }
}
