<?php

namespace Database\Factories;

use App\Enums\PlayerRank;
use App\Enums\PlayerType;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        $name = fake()->name();

        return [
            'team_id' => Team::factory(),
            'name' => $name,
            'avatar_url' => 'https://ui-avatars.com/api/?name='.urlencode($name).'&background=random',
            'type' => fake()->randomElement(PlayerType::cases()),
            'rank' => fake()->randomElement(PlayerRank::cases()),
            'discord_id' => (string) fake()->unique()->numerify('##################'),
            'bank_screenshots_discord_thread_id' => null,
        ];
    }
}
