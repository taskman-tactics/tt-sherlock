<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Admin;
use App\Models\Modifier;
use App\Models\Player;
use App\Models\Submission;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'status' => SubmissionStatus::Pending,
            'task_id' => Task::factory(),
            'submitted_by' => null,
            'discord_thread_id' => fake()->optional()->numerify('##################'),
            'notes' => fake()->optional()->sentence(),
            'screenshot_url' => fake()->optional()->url(),
            'approved_at' => null,
            'approved_by' => null,
        ];
    }

    public function submittedBy(?Player $player = null): static {
        return $this->state(fn (array $attributes): array => [
            'submitted_by' => $player?->id ?? Player::factory(),
        ]);
    }

    public function withModifiers(int $count = 2): static {
        return $this->hasAttached(Modifier::factory()->count($count));
    }

    public function approved(?Admin $admin = null): static {
        return $this->state(fn (array $attributes): array => [
            'status' => SubmissionStatus::Approved,
            'approved_at' => now(),
            'approved_by' => $admin?->id ?? Admin::factory(),
        ]);
    }

    public function rejected(?Admin $admin = null): static {
        return $this->state(fn (array $attributes): array => [
            'status' => SubmissionStatus::Rejected,
            'approved_at' => now(),
            'approved_by' => $admin?->id ?? Admin::factory(),
        ]);
    }

    public function failed(): static {
        return $this->state(fn (array $attributes): array => [
            'status' => SubmissionStatus::Failed,
            'discord_thread_id' => null,
        ]);
    }
}
