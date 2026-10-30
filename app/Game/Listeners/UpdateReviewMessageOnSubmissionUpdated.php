<?php

namespace App\Game\Listeners;

use App\Discord\Submissions\SubmissionMessage;
use App\Enums\Discord\KnownServer;
use App\Game\Events\SubmissionUpdated;
use App\Models\Submission;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\Message;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use React\Promise\PromiseInterface;
use Throwable;

class UpdateReviewMessageOnSubmissionUpdated {
    use HasLaracord;

    public function handle(SubmissionUpdated $event): void {
        $submission = $event->submission;
        $submission->loadMissing([
            'task.activity.territory',
            'submittedBy',
            'approvedBy',
            'modifiers',
        ]);

        if (! filled($submission->discord_thread_id)) {
            $this->logger()->error(
                "Submission #{$submission->id} has no Review thread to update.",
            );

            return;
        }

        $territory = $submission->task->activity->territory;
        $channelId = $territory->discord_channel_id;

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Failed to resolve parent channel for submission #{$submission->id} Review thread.",
            );

            return;
        }

        $channel->threads->fetch($submission->discord_thread_id)->then(
            function (Thread $thread) use ($submission) {
                return $this->updateReviewMessage($thread, $submission)->then(
                    null,
                    function ($error) use ($submission) {
                        $this->logger()->error(
                            "Failed to update submission #{$submission->id} review message: {$this->errorMessage($error)}",
                        );
                    },
                );
            },
            function ($error) use ($submission) {
                $this->logger()->error(
                    "Failed to resolve Review thread for submission #{$submission->id}: {$this->errorMessage($error)}",
                );
            },
        );
    }

    private function updateReviewMessage(Thread $thread, Submission $submission): PromiseInterface {
        return $thread->getMessageHistory(['after' => '0', 'limit' => 1])->then(
            function ($messages) use ($submission) {
                /** @var Message|null $message */
                $message = $messages->first();

                if ($message === null) {
                    throw new \RuntimeException('Review thread has no messages.');
                }

                // Discord clears components when an edit omits them — rebuild Approve/Deny.
                $builder = $this->message()
                    ->routePrefix('submit')
                    ->body(SubmissionMessage::body($submission))
                    ->button('Approve', style: 'success', route: "approve:{$submission->id}")
                    ->button('Deny', style: 'danger', route: "deny:{$submission->id}")
                    ->build();

                return $message->edit($builder);
            },
        );
    }

    private function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
