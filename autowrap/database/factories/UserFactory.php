<?php

namespace Database\Factories;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Kasir,
            'is_active' => true,
            'remember_token' => null,
        ];
    }

    public function pemilik(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Pemilik]);
    }

    public function kasir(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Kasir]);
    }

    public function teknisi(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Teknisi]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
