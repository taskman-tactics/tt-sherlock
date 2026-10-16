<?php

namespace App\Events;

use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Laracord;
use Throwable;

class MentionWatch extends Event
{
    const string TARGET_SERVER = 'taskman-tactics';
    const string WATCHED_USER = 'alan';

    /**
     * The event handler.
     *
     * @var string
     */
    protected $handler = Events::MESSAGE_CREATE;

    /**
     * Determine if the event is enabled.
     *
     * @var bool
     */
    protected $enabled = false;

    /**
     * Create a new event instance.
     */
    public function __construct(Laracord $bot)
    {
        parent::__construct($bot);

        if (! $this->isEnabled()) {
            $this->console()->warn(
                'Mention watch is disabled. Configure known server '.self::TARGET_SERVER.' and known user '.self::WATCHED_USER.'.'
            );
        }
    }

    /**
     * Determine if the event is enabled.
     */
    public function isEnabled(): bool
    {
        return parent::isEnabled()
            && $this->getKnownServerId(self::TARGET_SERVER) !== null
            && $this->getKnownUserId(self::WATCHED_USER) !== null;
    }

    /**
     * Handle the event.
     */
    public function handle(Message $message, Discord $discord): void
    {
        $targetServerId = $this->getKnownServerId(self::TARGET_SERVER);
        $watchedUserId = $this->getKnownUserId(self::WATCHED_USER);

        if ($targetServerId === null || $watchedUserId === null) {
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

        $watchedMention = $this->mentionUser(self::WATCHED_USER);
        $kelticMention = $this->mentionUser('keltic');
        $content = "Hey {$watchedMention}, {$kelticMention} wanted you to know someone is looking for you!";

        $this
            ->message()
            ->body($content)
            ->reply($message)
            ->then(null, function ($error) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;

                $this->console()->error("Failed to send mention reply: {$reason}");
            });
    }

    public function getKnownServerId(string $server): ?string
    {
        return config("discord.known.servers.{$server}.id");
    }

    public function getKnownUserId(string $user): ?string
    {
        return config("discord.known.users.{$user}");
    }

    public function mentionUser(string $user): string
    {
        $userId = $this->getKnownUserId($user);
        return "<@{$userId}>";
    }
}
