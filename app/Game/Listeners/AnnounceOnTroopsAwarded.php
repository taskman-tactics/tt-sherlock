<?php

namespace App\Game\Listeners;

use App\Enums\Discord\KnownServer;
use App\Enums\TroopsAwardReason;
use App\Game\Events\TroopsAwarded;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;

class AnnounceOnTroopsAwarded {
    use PostsDiscordAnnouncements;

    public function handle(TroopsAwarded $event): void {
        if ($event->reason !== TroopsAwardReason::TaskCompleted || $event->player === null) {
            return;
        }

        $channelId = $event->team->tasker_submissions_discord_channel_id;

        if ($channelId === null) {
            $this->logger()->error(
                "Cannot announce troops for team #{$event->team->id}: tasker submissions channel id is missing.",
            );

            return;
        }

        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel) {
            $this->logger()->error(
                "Cannot announce troops for team #{$event->team->id}: could not resolve channel {$channelId}.",
            );

            return;
        }

        $body = "<@{$event->player->discord_id}> completed {$event->taskName}"
            ." and was awarded {$event->amount} troops! (Now {$event->newTotal})";

        $builder = MessageBuilder::new()
            ->setContent($body)
            ->setAllowedMentions(
                AllowedMentions::none()->addUser($event->player->discord_id),
            );

        $channel->sendMessage($builder)->then(
            null,
            function ($error) use ($event) {
                $this->logger()->error(
                    "Failed to announce troops for team #{$event->team->id}: {$this->announcementErrorMessage($error)}",
                );
            },
        );
    }
}
