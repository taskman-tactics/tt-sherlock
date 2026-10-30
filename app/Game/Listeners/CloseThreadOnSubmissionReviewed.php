<?php

namespace App\Game\Listeners;

use App\Discord\Submissions\SubmissionMessage;
use App\Enums\Discord\KnownServer;
use App\Game\Events\SubmissionApproved;
use App\Game\Events\SubmissionRejected;
use App\Models\Submission;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\Message;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use React\Promise\PromiseInterface;
use Throwable;

class CloseThreadOnSubmissionReviewed {
    use HasLaracord;

    public function handle(SubmissionApproved|SubmissionRejected $event): void {
        $submission = $event->submission;
        $submission->loadMissing([
            'task.activity.territory',
            'submittedBy',
            'approvedBy',
            'modifiers',
        ]);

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
                    fn () => $this->finalizeThread($thread, $submission),
                    function ($error) use ($thread, $submission) {
                        $this->logger()->error(
                            "Failed to update submission #{$submission->id} review message: {$this->errorMessage($error)}",
                        );

                        return $this->finalizeThread($thread, $submission);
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

                $builder = MessageBuilder::new()
                    ->setContent(SubmissionMessage::body($submission))
                    ->setComponents([]);

                return $message->edit($builder);
            },
        );
    }

    private function finalizeThread(Thread $thread, Submission $submission): PromiseInterface {
        $title = SubmissionMessage::threadTitle($submission);

        return $thread->rename($title)->then(
            fn () => $thread->archive(),
            function ($error) use ($thread, $submission) {
                $this->logger()->error(
                    "Failed to rename submission #{$submission->id} thread: {$this->errorMessage($error)}",
                );

                return $thread->archive();
            },
        )->then(null, function ($error) use ($submission) {
            $this->logger()->error(
                "Failed to close submission #{$submission->id} thread: {$this->errorMessage($error)}",
            );
        });
    }

    private function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
