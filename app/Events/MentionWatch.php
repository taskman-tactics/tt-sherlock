<?php

namespace App\Events;

use App\Enums\Discord\DiscordServer;
use App\Enums\Discord\DiscordUser;
use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Laracord;
use Throwable;

class MentionWatch extends Event
{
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
                'Mention watch is disabled. Configure known server '.DiscordServer::TaskmanTactics->value
                .' and known user '.DiscordUser::Alan->value.'.'
            );
        }
    }

    /**
     * Determine if the event is enabled.
     */
    public function isEnabled(): bool
    {
        return parent::isEnabled()
            && DiscordServer::TaskmanTactics->getId() !== null
            && DiscordUser::Alan->getId() !== null;
    }

    /**
     * Handle the event.
     */
    public function handle(Message $message, Discord $discord): void
    {
        $targetServerId = DiscordServer::TaskmanTactics->getId();
        $watchedUserId = DiscordUser::Alan->getId();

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

        $watchedMention = DiscordUser::Alan->getMention();
        $kelticMention = DiscordUser::Keltic->getMention();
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
}
