<?php

namespace App\Discord\Submissions;

use App\Enums\Discord\KnownRole;
use App\Enums\SubmissionStatus;
use App\Models\TaskerSubmission;

class TaskerSubmissionMessage {
    public static function threadTitle(TaskerSubmission $submission): string {
        return "{$submission->status->getEmoji()} Tasker Submission #{$submission->id}";
    }

    public static function statusLine(TaskerSubmission $submission): string {
        $emoji = $submission->status->getEmoji();
        $label = match ($submission->status) {
            SubmissionStatus::Pending => 'Pending',
            SubmissionStatus::Approved => 'Approved',
            SubmissionStatus::Rejected => 'Rejected',
            SubmissionStatus::Failed => 'Failed',
        };

        if (
            $submission->status === SubmissionStatus::Pending
            || $submission->status === SubmissionStatus::Failed
        ) {
            return "**Status:** {$emoji} {$label}";
        }

        $reviewerId = $submission->approvedBy?->discord_user_id;
        $reviewer = $reviewerId !== null ? " by <@{$reviewerId}>" : '';

        return "**Status:** {$emoji} {$label}{$reviewer}";
    }

    public static function body(TaskerSubmission $submission): string {
        $submission->loadMissing([
            'submittedBy',
            'approvedBy',
        ]);

        $playerDiscordId = $submission->submittedBy?->discord_id;
        $passive = $submission->is_passive ? 'Yes' : 'No';

        $lines = [
            KnownRole::Admin->getMention(),
            '',
            self::statusLine($submission),
            "**Tier:** {$submission->tier->name}",
            "**Task:** {$submission->task_name}",
            "**Passive:** {$passive}",
            '**Submitted by:** '.($playerDiscordId !== null ? "<@{$playerDiscordId}>" : 'Unknown'),
        ];

        if (filled($submission->notes)) {
            $lines[] = "**Notes:** {$submission->notes}";
        }

        return implode("\n", $lines);
    }
}
