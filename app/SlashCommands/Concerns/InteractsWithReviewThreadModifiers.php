<?php

namespace App\SlashCommands\Concerns;

use App\Enums\Discord\KnownRole;
use App\Enums\SubmissionStatus;
use App\Game\GameCoordinator;
use App\Models\Admin;
use App\Models\Submission;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\Member;
use React\Promise\PromiseInterface;

trait InteractsWithReviewThreadModifiers {
    private const int MAX_SELECT_OPTIONS = 25;

    protected GameCoordinator $coordinator;

    public function coordinator(): GameCoordinator {
        if (isset($this->coordinator)) {
            return $this->coordinator;
        }

        return $this->coordinator = app(GameCoordinator::class);
    }

    private function adminFor(Interaction $interaction): ?Admin {
        if (! $this->memberHasAdminRole($interaction->member)) {
            return null;
        }

        return Admin::where('discord_user_id', $interaction->user->id)->first();
    }

    private function adminGateMessage(Interaction $interaction): ?string {
        if (! $this->memberHasAdminRole($interaction->member)) {
            return 'Only admins can manage submission modifiers.';
        }

        if ($this->adminFor($interaction) === null) {
            return 'Your admin account is not synced yet. Try again in a minute.';
        }

        return null;
    }

    private function pendingReviewSubmissionFor(?string $threadId): ?Submission {
        if ($threadId === null) {
            return null;
        }

        $submission = Submission::query()
            ->where('discord_thread_id', $threadId)
            ->first();

        if ($submission === null || $submission->status !== SubmissionStatus::Pending) {
            return null;
        }

        return $submission;
    }

    private function reviewThreadGateMessage(?string $threadId): ?string {
        if ($threadId === null) {
            return 'This command can only be used inside a review thread.';
        }

        $submission = Submission::query()
            ->where('discord_thread_id', $threadId)
            ->first();

        if ($submission === null) {
            return 'This command can only be used inside a review thread.';
        }

        if ($submission->status !== SubmissionStatus::Pending) {
            return 'Modifiers can only be changed on pending submissions.';
        }

        return null;
    }

    private function memberHasAdminRole(?Member $member): bool {
        $adminRoleId = KnownRole::Admin->getId();
        if ($adminRoleId === null || $member === null) {
            return false;
        }

        return $member->roles->has($adminRoleId);
    }

    private function ephemeral(Interaction $interaction, string $content): PromiseInterface {
        return $this->message()->body($content)->reply($interaction, ephemeral: true);
    }

    private function updateEphemeral(Interaction $interaction, string $content): PromiseInterface {
        return $interaction->updateOriginalResponse(
            MessageBuilder::new()->setContent($content),
        );
    }
}
