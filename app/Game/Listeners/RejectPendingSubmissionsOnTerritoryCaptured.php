<?php

namespace App\Game\Listeners;

use App\Discord\Submissions\SubmissionMessage;
use App\Enums\Discord\KnownServer;
use App\Enums\SubmissionStatus;
use App\Game\Events\TerritoryCaptured;
use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Game\GameCoordinator;
use App\Models\Submission;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Promise\resolve;

class RejectPendingSubmissionsOnTerritoryCaptured {
    use HasLaracord;

    public function __construct(
        private readonly GameCoordinator $coordinator,
    ) {}

    public function handle(TerritoryCaptured $event): void {
        $pending = Submission::query()
            ->where('status', SubmissionStatus::Pending)
            ->whereKeyNot($event->submission->id)
            ->whereHas(
                'submittedBy',
                fn ($query) => $query->where('team_id', $event->team->id),
            )
            ->whereHas(
                'task.activity',
                fn ($query) => $query->where('territory_id', $event->territory->id),
            )
            ->with(['task.activity.territory'])
            ->get();

        $territoryName = $event->territory->name;
        $body = SubmissionMessage::automaticallyRejectedAfterCapture($territoryName);

        foreach ($pending as $submission) {
            $this->explainThenReject($submission, $body);
        }
    }

    private function explainThenReject(Submission $submission, string $body): void {
        $this->postExplanation($submission, $body)->then(
            fn () => $this->rejectSafely($submission),
            function ($error) use ($submission) {
                $this->logger()->error(
                    "Failed to post auto-reject explanation for submission #{$submission->id}: {$this->errorMessage($error)}",
                );

                $this->rejectSafely($submission);
            },
        );
    }

    private function postExplanation(Submission $submission, string $body): PromiseInterface {
        $threadId = $submission->discord_thread_id;

        if ($threadId === null) {
            $this->logger()->error(
                "Skipping auto-reject explanation for submission #{$submission->id}: Review thread id is missing.",
            );

            return resolve(null);
        }

        $submission->loadMissing(['task.activity.territory']);
        $channelId = $submission->task->activity->territory->discord_channel_id;

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Skipping auto-reject explanation for submission #{$submission->id}: could not resolve Territory channel.",
            );

            return resolve(null);
        }

        return $channel->threads->fetch($threadId)->then(
            function (Thread $thread) use ($body) {
                $builder = MessageBuilder::new()
                    ->setContent($body)
                    ->setAllowedMentions(AllowedMentions::none());

                return $thread->sendMessage($builder);
            },
        );
    }

    private function rejectSafely(Submission $submission): void {
        try {
            $this->coordinator->rejectSubmission($submission, null);
        } catch (InvalidSubmissionStatus) {
            $this->logger()->info(
                "Skipped auto-reject for submission #{$submission->id}: no longer pending.",
            );
        }
    }

    private function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
