<?php

namespace Database\Factories;

use App\Models\GameEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameEvent>
 */
class GameEventFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'event' => fake()->randomElement([
                'App\\Game\\Events\\SubmissionCreated',
                'App\\Game\\Events\\SubmissionApproved',
                'App\\Game\\Events\\SubmissionRejected',
                'App\\Game\\Events\\AttackFailed',
                'App\\Game\\Events\\TerritoryCaptured',
                'App\\Game\\Events\\PointsAwarded',
            ]),
            'payload' => [
                'example' => true,
            ],
            'created_at' => now(),
        ];
    }
}
