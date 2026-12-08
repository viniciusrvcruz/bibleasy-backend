<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Auth\AdminAuthProvider;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'auth_provider' => AdminAuthProvider::GOOGLE->value,
        ];
    }
}
