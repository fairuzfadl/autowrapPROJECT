<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            // Plat ternormalisasi: huruf besar, spasi tunggal. Contoh "D 1234 ABC".
            'plate_number' => strtoupper(fake()->unique()->bothify('D #### ???')),
            'car_model' => fake()->randomElement(['Toyota Avanza', 'Honda Brio', 'Daihatsu Xenia', 'Toyota Fortuner', 'Suzuki Ertiga']),
        ];
    }
}
