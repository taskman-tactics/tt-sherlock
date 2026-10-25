<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\Territory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Territory>
 */
class TerritoryFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        $baseHitpoints = fake()->numberBetween(1, 500);
        $maxHitpoints = fake()->numberBetween($baseHitpoints, 1000);

        return [
            'region_id' => Region::factory(),
            'name' => fake()->unique()->company(),
            'discord_channel_id' => null,
            'slug' => fn (array $attributes): string => Str::slug($attributes['name']).'-'.fake()->unique()->numerify('####'),
            'base_hitpoints' => $baseHitpoints,
            'max_hitpoints' => $maxHitpoints,
            'current_hitpoints' => fake()->numberBetween(0, $maxHitpoints),
        ];
    }
}
