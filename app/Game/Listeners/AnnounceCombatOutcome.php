<?php

namespace App\Game\Listeners;

use App\Enums\Discord\KnownServer;
use App\Models\Submission;
use App\Models\Territory;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Thread\Thread;
use Laracord\HasLaracord;
use Throwable;

abstract class AnnounceCombatOutcome {
    use HasLaracord;

    protected function postToReviewThread(Submission $submission, string $body): void {
        $threadId = $submission->discord_thread_id;

        if ($threadId === null) {
            $this->logger()->error(
                "Cannot announce combat outcome for submission #{$submission->id}: Review thread id is missing.",
            );

            return;
        }

        $submission->loadMissing(['task.activity.territory']);
        $channelId = $submission->task->activity->territory->discord_channel_id;

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Cannot announce combat outcome for submission #{$submission->id}: could not resolve Territory channel.",
            );

            return;
        }

        $channel->threads->fetch($threadId)->then(
            function (Thread $thread) use ($submission, $body) {
                return $this->sendMessage($thread, $body)->then(
                    null,
                    function ($error) use ($submission) {
                        $this->logger()->error(
                            "Failed to post combat outcome in Review thread for submission #{$submission->id}: {$this->errorMessage($error)}",
                        );
                    },
                );
            },
            function ($error) use ($submission) {
                $this->logger()->error(
                    "Cannot announce combat outcome for submission #{$submission->id}: {$this->errorMessage($error)}",
                );
            },
        );
    }

    protected function postToTerritoryChannel(Territory $territory, string $body): void {
        $channelId = $territory->discord_channel_id;

        if ($channelId === null) {
            $this->logger()->error(
                "Cannot announce combat outcome for territory #{$territory->id}: Discord channel id is missing.",
            );

            return;
        }

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Cannot announce combat outcome for territory #{$territory->id}: could not resolve Territory channel {$channelId}.",
            );

            return;
        }

        $this->sendMessage($channel, $body)->then(
            null,
            function ($error) use ($territory) {
                $this->logger()->error(
                    "Failed to post combat outcome in Territory channel for territory #{$territory->id}: {$this->errorMessage($error)}",
                );
            },
        );
    }

    protected function sendMessage(Channel|Thread $target, string $body) {
        $builder = MessageBuilder::new()
            ->setContent($body)
            ->setAllowedMentions(AllowedMentions::none());

        return $target->sendMessage($builder);
    }

    protected function errorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
