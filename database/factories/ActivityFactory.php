<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Territory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'territory_id' => Territory::factory(),
            'name' => fake()->unique()->company(),
            'kph' => fake()->numberBetween(0, 500),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
