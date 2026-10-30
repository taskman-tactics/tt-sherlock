<?php

namespace Database\Factories;

use App\Enums\ReinforcementStatus;
use App\Models\Player;
use App\Models\Reinforcement;
use App\Models\Team;
use App\Models\Territory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reinforcement>
 */
class ReinforcementFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        $size = fake()->numberBetween(1, 5);

        return [
            'status' => ReinforcementStatus::Dispatched,
            'team_id' => Team::factory(),
            'territory_id' => Territory::factory(),
            'size' => $size,
            'troops' => $size * 10,
            'dispatched_by' => Player::factory(),
            'arrives_at' => now()->addHours(6),
        ];
    }
}
