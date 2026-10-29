<?php

namespace Database\Factories;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        $name = fake()->name();

        return [
            'name' => $name,
            'email' => fake()->unique()->safeEmail(),
            'avatar_url' => 'https://ui-avatars.com/api/?name='.urlencode($name).'&background=random',
            'discord_user_id' => (string) fake()->unique()->numerify('##################'),
            'email_verified_at' => now(),
            'password' => 'password',
        ];
    }

    public function withoutEmail(): static {
        return $this->state(fn (): array => [
            'email' => null,
            'email_verified_at' => null,
        ]);
    }
}
