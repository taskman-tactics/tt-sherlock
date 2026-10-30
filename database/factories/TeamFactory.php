<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'name' => fake()->unique()->colorName().' '.fake()->unique()->word(),
            'color' => fake()->hexColor(),
            'icon_url' => null,
            'avatar_url' => null,
            'discord_role_id' => (string) fake()->unique()->numerify('##################'),
            'discord_section_id' => null,
            'tasker_submissions_discord_channel_id' => null,
            'bank_screenshots_discord_channel_id' => null,
            'points' => fake()->numberBetween(0, 1000),
            'troops' => 0,
        ];
    }

    public function withImages(): static {
        return $this->state(fn (array $attributes): array => [
            'icon_url' => 'teams/icons/example-icon.png',
            'avatar_url' => 'teams/avatars/example-avatar.png',
        ]);
    }
}
