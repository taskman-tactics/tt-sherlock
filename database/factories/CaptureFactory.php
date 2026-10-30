<?php

namespace Database\Factories;

use App\Models\Capture;
use App\Models\Submission;
use App\Models\Team;
use App\Models\Territory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Capture>
 */
class CaptureFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'team_id' => Team::factory(),
            'territory_id' => Territory::factory(),
            'submission_id' => Submission::factory(),
            'points_awarded' => fake()->numberBetween(1, 5),
        ];
    }
}
