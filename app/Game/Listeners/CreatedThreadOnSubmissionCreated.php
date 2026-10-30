<?php

namespace App\Game\Listeners;

use App\Discord\Submissions\SubmissionMessage;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\SubmissionStatus;
use App\Game\Events\SubmissionCreated;
use App\Models\Submission;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use Throwable;

class CreatedThreadOnSubmissionCreated {
    use HasLaracord;

    public function handle(SubmissionCreated $event): void {
        $submission = $event->submission;
        $submission->loadMissing([
            'task.activity.territory',
            'submittedBy',
            'modifiers',
        ]);

        $territory = $submission->task->activity->territory;
        $channelId = $territory->discord_channel_id;

        if ($channelId === null) {
            $this->markFailed($submission, 'Territory has no Discord channel.');

            return;
        }

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->markFailed($submission, "Could not resolve Discord channel {$channelId}.");

            return;
        }

        $channel->startThread([
            'name' => SubmissionMessage::threadTitle($submission),
        ])->then(
            function (Thread $thread) use ($submission) {
                $submission->discord_thread_id = $thread->id;
                $submission->save();

                return $this->postSubmissionMessage($thread, $submission)->then(
                    null,
                    function ($error) use ($submission) {
                        $this->markFailed($submission, $this->errorMessage($error));
                    },
                );
            },
            function ($error) use ($submission) {
                $this->markFailed($submission, $this->errorMessage($error));
            },
        );
    }

    private function postSubmissionMessage(Thread $thread, Submission $submission) {
        $message = $this->message()
            ->routePrefix('submit')
            ->body(SubmissionMessage::body($submission))
            ->button('Approve', style: 'success', route: "approve:{$submission->id}")
            ->button('Deny', style: 'danger', route: "deny:{$submission->id}");

        if (filled($submission->screenshot_url)) {
            $message->file($submission->screenshot_url, 'screenshot.png');
        }

        $builder = $message->build()->setAllowedMentions(
            AllowedMentions::none()
                ->addRole(KnownRole::Admin->getId())
                ->addUser($submission->submittedBy->discord_id),
        );

        return $thread->sendMessage($builder);
    }

    private function markFailed(Submission $submission, string $reason): void {
        $this->logger()->error("Failed to create Discord thread for submission #{$submission->id}: {$reason}");

        $submission->status = SubmissionStatus::Failed;
        $submission->save();
    }

    private function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
