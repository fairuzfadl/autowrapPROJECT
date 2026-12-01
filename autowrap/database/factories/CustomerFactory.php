<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Format 62..., unik; sengaja nomor acak, bukan nomor orang sungguhan.
            'whatsapp' => '62812'.fake()->unique()->numerify('#######'),
            'consent_data' => true,
            'consent_reminder' => false,
            'deleted_at' => null,
        ];
    }

    public function withReminderConsent(): static
    {
        return $this->state(fn (array $attributes) => ['consent_reminder' => true]);
    }
}
