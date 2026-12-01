<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Pelanggan demo: nama fiktif dan nomor WhatsApp palsu (628120000xxxx). Bukan pelanggan sungguhan.
     */
    public function run(): void
    {
        $customers = [
            ['Rina Marlina (demo)', '6281200001001', true, true, 'D 1234 ABC', 'Toyota Avanza'],
            ['Bayu Saputra (demo)', '6281200001002', true, false, 'D 5678 XY', 'Honda Brio'],
            ['Maya Anggraini (demo)', '6281200001003', true, true, 'T 4321 KL', 'Toyota Fortuner'],
        ];

        foreach ($customers as [$name, $whatsapp, $consentData, $consentReminder, $plate, $model]) {
            $customer = Customer::query()->updateOrCreate(
                ['whatsapp' => $whatsapp],
                ['name' => $name, 'consent_data' => $consentData, 'consent_reminder' => $consentReminder],
            );

            Vehicle::query()->updateOrCreate(
                ['plate_number' => $plate],
                ['customer_id' => $customer->id, 'car_model' => $model],
            );
        }
    }
}
