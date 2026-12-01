<?php

namespace Database\Seeders;

use App\Models\WorkArea;
use Illuminate\Database\Seeder;

class WorkAreaSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['A1', 'A2', 'A3', 'A4', 'A5', 'A6'] as $name) {
            WorkArea::query()->updateOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
