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

trait PostsDiscordAnnouncements {
    use HasLaracord;

    protected function postToReviewThread(Submission $submission, string $body): void {
        $threadId = $submission->discord_thread_id;

        if ($threadId === null) {
            $this->logger()->error(
                "Cannot announce for submission #{$submission->id}: Review thread id is missing.",
            );

            return;
        }

        $submission->loadMissing(['task.activity.territory']);
        $channelId = $submission->task->activity->territory->discord_channel_id;

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Cannot announce for submission #{$submission->id}: could not resolve Territory channel.",
            );

            return;
        }

        $channel->threads->fetch($threadId)->then(
            function (Thread $thread) use ($submission, $body) {
                return $this->sendAnnouncement($thread, $body)->then(
                    null,
                    function ($error) use ($submission) {
                        $this->logger()->error(
                            "Failed to post announcement in Review thread for submission #{$submission->id}: {$this->announcementErrorMessage($error)}",
                        );
                    },
                );
            },
            function ($error) use ($submission) {
                $this->logger()->error(
                    "Cannot announce for submission #{$submission->id}: {$this->announcementErrorMessage($error)}",
                );
            },
        );
    }

    protected function postToTerritoryChannel(
        Territory $territory,
        string $body,
        ?AllowedMentions $allowedMentions = null,
    ): void {
        $channelId = $territory->discord_channel_id;

        if ($channelId === null) {
            $this->logger()->error(
                "Cannot announce for territory #{$territory->id}: Discord channel id is missing.",
            );

            return;
        }

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Cannot announce for territory #{$territory->id}: could not resolve Territory channel {$channelId}.",
            );

            return;
        }

        $this->sendAnnouncement($channel, $body, $allowedMentions)->then(
            null,
            function ($error) use ($territory) {
                $this->logger()->error(
                    "Failed to post announcement in Territory channel for territory #{$territory->id}: {$this->announcementErrorMessage($error)}",
                );
            },
        );
    }

    protected function sendAnnouncement(
        Channel|Thread $target,
        string $body,
        ?AllowedMentions $allowedMentions = null,
    ) {
        $builder = MessageBuilder::new()
            ->setContent($body)
            ->setAllowedMentions($allowedMentions ?? AllowedMentions::none());

        return $target->sendMessage($builder);
    }

    protected function announcementErrorMessage(mixed $error): string {
        return $error instanceof Throwable ? $error->getMessage() : (string) $error;
    }
}
