<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\DinkStatus;
use App\Enums\DinkType;
use App\Models\Dink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dink>
 */
class DinkFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'status' => fake()->randomElement(DinkStatus::cases()),
            'content' => fake()->optional()->sentence(),
            'extra' => [],
            'type' => fake()->randomElement(DinkType::cases()),
            'player_name' => fake()->userName(),
            'account_type' => fake()->randomElement(AccountType::cases()),
            'seasonal_world' => fake()->boolean(),
            'dink_account_hash' => fake()->sha256(),
            'embeds' => [],
            'clan_name' => fake()->optional()->word(),
            'group_iron_clan_name' => fake()->optional()->word(),
            'discord_user_id' => (string) fake()->numerify('##################'),
            'discord_user_name' => fake()->optional()->userName(),
            'discord_user_avatar_hash' => fake()->optional()->md5(),
            'world' => fake()->optional()->numberBetween(301, 600),
            'region_id' => fake()->optional()->numberBetween(1, 20000),
            'image_path' => null,
        ];
    }

    public function withImage(string $path = 'dinks/example.png'): static {
        return $this->state(fn (array $attributes): array => [
            'image_path' => $path,
        ]);
    }
}
