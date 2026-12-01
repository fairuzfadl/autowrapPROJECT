<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'duration_minutes' => 60,
            'warranty_days' => 0,
            'reminder_interval_days' => null,
            'is_active' => true,
        ];
    }

    public function durationMinutes(int $minutes): static
    {
        return $this->state(fn (array $attributes) => ['duration_minutes' => $minutes]);
    }

    public function withWarranty(int $warrantyDays, ?int $reminderIntervalDays = null): static
    {
        return $this->state(fn (array $attributes) => [
            'warranty_days' => $warrantyDays,
            'reminder_interval_days' => $reminderIntervalDays,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
