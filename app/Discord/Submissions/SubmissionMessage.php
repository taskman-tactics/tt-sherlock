<?php

namespace App\Discord\Submissions;

use App\Enums\Discord\KnownRole;
use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Models\Territory;

class SubmissionMessage {
    public static function threadTitle(Submission $submission): string {
        return "{$submission->status->getEmoji()} Submission #{$submission->id}";
    }

    public static function mapUrl(Territory $territory): string {
        return "https://map.taskman-tactics.win/territories/{$territory->slug}";
    }

    public static function automaticallyRejectedAfterCapture(string $territoryName): string {
        return "This submission was automatically rejected because your team just captured {$territoryName}.";
    }

    public static function statusLine(Submission $submission): string {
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

    public static function body(Submission $submission): string {
        $submission->loadMissing([
            'task.activity.territory',
            'submittedBy',
            'approvedBy',
            'modifiers',
        ]);

        $task = $submission->task;
        $activity = $task->activity;
        $territory = $activity->territory;
        $playerDiscordId = $submission->submittedBy?->discord_id;

        $lines = [
            KnownRole::Admin->getMention(),
            '',
            self::statusLine($submission),
            "**Territory:** [{$territory->name}](".self::mapUrl($territory).')',
            "**Activity:** {$activity->name}",
            "**Task:** {$task->name}",
            '**Submitted by:** '.($playerDiscordId !== null ? "<@{$playerDiscordId}>" : 'Unknown'),
        ];

        if (filled($submission->notes)) {
            $lines[] = "**Notes:** {$submission->notes}";
        }

        if ($submission->modifiers->isNotEmpty()) {
            $lines[] = '**Modifiers:**';
            foreach ($submission->modifiers as $modifier) {
                $impactsMinimum = $modifier->impacts_minimum ? '*' : '';
                $line = "- {$modifier->label}{$impactsMinimum}";

                if (filled($modifier->description)) {
                    $line .= " - {$modifier->description}";
                }

                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    public static function withUpdatedStatus(string $existingContent, Submission $submission): string {
        $updated = preg_replace(
            '/\*\*Status:\*\*.+/u',
            self::statusLine($submission),
            $existingContent,
            1,
        );

        return is_string($updated) ? $updated : $existingContent;
    }
}
