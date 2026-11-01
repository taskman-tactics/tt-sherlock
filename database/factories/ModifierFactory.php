<?php

namespace Database\Factories;

use App\Models\Modifier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Modifier>
 */
class ModifierFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'label' => fake()->unique()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'additional_roll' => fake()->bothify('1d##'),
            'troops_cost' => fake()->numberBetween(0, 20),
            'impacts_minimum' => fake()->boolean(20),
        ];
    }
}
