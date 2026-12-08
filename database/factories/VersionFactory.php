<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VersionLanguageEnum;
use App\Models\Version;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Version>
 */
class VersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'abbreviation' => fake()->words(2, true),
            'name' => fake()->words(4, true),
            'language' => VersionLanguageEnum::ENGLISH->value,
            'copyright' => fake()->sentence(),
        ];
    }
}
