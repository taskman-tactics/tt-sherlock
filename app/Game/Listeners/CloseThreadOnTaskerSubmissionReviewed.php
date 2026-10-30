<?php

namespace App\Game\Listeners;

use App\Discord\Submissions\TaskerSubmissionMessage;
use App\Enums\Discord\KnownServer;
use App\Game\Events\TaskerSubmissionApproved;
use App\Game\Events\TaskerSubmissionRejected;
use App\Models\TaskerSubmission;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\Message;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use React\Promise\PromiseInterface;
use Throwable;

class CloseThreadOnTaskerSubmissionReviewed {
    use HasLaracord;

    public function handle(TaskerSubmissionApproved|TaskerSubmissionRejected $event): void {
        $submission = $event->taskerSubmission;
        $submission->loadMissing([
            'submittedBy.team',
            'approvedBy',
        ]);

        $channelId = $submission->submittedBy?->team?->tasker_submissions_discord_channel_id;

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Failed to resolve parent channel for tasker submission #{$submission->id} Review thread.",
            );

            return;
        }

        if ($submission->discord_thread_id === null) {
            $this->logger()->error(
                "Tasker submission #{$submission->id} has no Review thread id.",
            );

            return;
        }

        $channel->threads->fetch($submission->discord_thread_id)->then(
            function (Thread $thread) use ($submission) {
                return $this->updateReviewMessage($thread, $submission)->then(
                    fn () => $this->finalizeThread($thread, $submission),
                    function ($error) use ($thread, $submission) {
                        $this->logger()->error(
                            "Failed to update tasker submission #{$submission->id} review message: {$this->errorMessage($error)}",
                        );

                        return $this->finalizeThread($thread, $submission);
                    },
                );
            },
            function ($error) use ($submission) {
                $this->logger()->error(
                    "Failed to resolve Review thread for tasker submission #{$submission->id}: {$this->errorMessage($error)}",
                );
            },
        );
    }

    private function updateReviewMessage(Thread $thread, TaskerSubmission $submission): PromiseInterface {
        return $thread->getMessageHistory(['after' => '0', 'limit' => 1])->then(
            function ($messages) use ($submission) {
                /** @var Message|null $message */
                $message = $messages->first();

                if ($message === null) {
                    throw new \RuntimeException('Review thread has no messages.');
                }

                $builder = MessageBuilder::new()
                    ->setContent(TaskerSubmissionMessage::body($submission))
                    ->setComponents([]);

                return $message->edit($builder);
            },
        );
    }

    private function finalizeThread(Thread $thread, TaskerSubmission $submission): PromiseInterface {
        $title = TaskerSubmissionMessage::threadTitle($submission);

        return $thread->rename($title)->then(
            fn () => $thread->archive(),
            function ($error) use ($thread, $submission) {
                $this->logger()->error(
                    "Failed to rename tasker submission #{$submission->id} thread: {$this->errorMessage($error)}",
                );

                return $thread->archive();
            },
        )->then(null, function ($error) use ($submission) {
            $this->logger()->error(
                "Failed to close tasker submission #{$submission->id} thread: {$this->errorMessage($error)}",
            );
        });
    }

    private function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
