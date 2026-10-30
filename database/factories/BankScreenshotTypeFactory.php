<?php

namespace Database\Factories;

use App\Models\BankScreenshotType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankScreenshotType>
 */
class BankScreenshotTypeFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'name' => fake()->unique()->words(2, true),
            'instructions' => fake()->paragraph(),
        ];
    }
}
