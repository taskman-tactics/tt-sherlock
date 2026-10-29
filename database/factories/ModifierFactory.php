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
            'additional_roll' => fake()->optional()->bothify('1d##'),
        ];
    }
}
