<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownUser;
use Discord\Builders\MessageBuilder;
use Discord\Discord;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Thread\Thread;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;
use Throwable;

class MentionWatch extends Event {
    protected $handler = WebSocketEvent::MESSAGE_CREATE;

    protected $enabled = false;

    public function handle(Message $message, Discord $discord): void {
        $targetServerId = KnownServer::default()->getId();
        $watchedUserId = KnownUser::Alan->getId();
        $kelticUserId = KnownUser::Keltic->getId();

        if ($targetServerId === null || $watchedUserId === null || $kelticUserId === null) {
            return;
        }

        if ($message->guild_id !== $targetServerId) {
            return;
        }

        if (! in_array($message->type, [Message::TYPE_DEFAULT, Message::TYPE_REPLY], true)) {
            return;
        }

        $authorId = $message->user_id;

        if ($authorId === null || $authorId === $discord->id || $message->author?->bot) {
            return;
        }

        if ($message->mentions->get('id', $watchedUserId) === null) {
            return;
        }

        $referencedMessageAuthorId = $message->referenced_message?->author?->id;
        if ($referencedMessageAuthorId === $watchedUserId) {
            return;
        }

        $channel = $message->channel;
        if (! $channel instanceof Channel && ! $channel instanceof Thread) {
            return;
        }

        if (! $this->canSeeChannel(KnownUser::Alan, $channel)
            || ! $this->canSeeChannel(KnownUser::Keltic, $channel)) {
            return;
        }

        $watchedMention = KnownUser::Alan->getMention();
        $kelticMention = KnownUser::Keltic->getMention();
        $content = "Hey {$watchedMention}, {$kelticMention} wanted you to know someone is looking for you!";

        $builder = MessageBuilder::new()
            ->setContent($content)
            ->setAllowedMentions(
                AllowedMentions::none()->addUser($kelticUserId),
            );

        $message->reply($builder)->then(null, function ($error) {
            $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;

            $this->logger()->error("Failed to send mention reply: {$reason}");
        });
    }

    private function canSeeChannel(KnownUser $user, Channel|Thread $channel): bool {
        $member = $user->getObjectInServer();
        if ($member === null) {
            return false;
        }

        $permissions = $member->getPermissions($channel);

        return $permissions?->view_channel === true;
    }
}
