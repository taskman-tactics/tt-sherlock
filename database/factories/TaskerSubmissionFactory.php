<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Enums\TaskTier;
use App\Models\Admin;
use App\Models\Player;
use App\Models\TaskerSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskerSubmission>
 */
class TaskerSubmissionFactory extends Factory {
    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'status' => SubmissionStatus::Pending,
            'tier' => fake()->randomElement(TaskTier::cases()),
            'task_name' => fake()->words(3, true),
            'is_passive' => fake()->boolean(20),
            'screenshot_url' => fake()->optional()->url(),
            'notes' => fake()->optional()->sentence(),
            'discord_thread_id' => fake()->optional()->numerify('##################'),
            'submitted_by' => null,
            'approved_at' => null,
            'approved_by' => null,
        ];
    }

    public function submittedBy(?Player $player = null): static {
        return $this->state(fn (array $attributes): array => [
            'submitted_by' => $player?->id ?? Player::factory(),
        ]);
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
