<?php

namespace Database\Factories;

use App\Models\BankScreenshot;
use App\Models\BankScreenshotType;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankScreenshot>
 */
class BankScreenshotFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'type_id' => BankScreenshotType::factory(),
            'player_id' => Player::factory(),
            'screenshot_url' => fake()->url(),
            'discord_message_id' => fake()->optional()->numerify('##################'),
        ];
    }

    public function forType(?BankScreenshotType $type = null): static {
        return $this->state(fn (array $attributes): array => [
            'type_id' => $type?->id ?? BankScreenshotType::factory(),
        ]);
    }

    public function forPlayer(?Player $player = null): static {
        return $this->state(fn (array $attributes): array => [
            'player_id' => $player?->id ?? Player::factory(),
        ]);
    }

    public function withoutDiscordMessage(): static {
        return $this->state(fn (array $attributes): array => [
            'discord_message_id' => null,
        ]);
    }
}
