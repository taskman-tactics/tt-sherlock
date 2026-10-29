<?php

namespace Database\Factories;

use App\Enums\DropTable;
use App\Enums\TaskStrategy;
use App\Models\Activity;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'activity_id' => Activity::factory(),
            'name' => fake()->unique()->company(),
            'strategy' => TaskStrategy::Regular,
            'drop_table' => DropTable::Main,
            'drop_rate_numerator' => 1,
            'drop_rate_denominator' => 8.0,
            'attack_roll' => fake()->bothify('??##'),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
