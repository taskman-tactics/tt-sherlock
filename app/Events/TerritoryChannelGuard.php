<?php

namespace App\Events;

use App\Enums\Discord\KnownRole;
use App\Models\Territory;
use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\WebSockets\Event as WebSocketEvent;
use Illuminate\Support\Facades\Cache;
use Laracord\Events\Event;
use Throwable;

class TerritoryChannelGuard extends Event {
    private const TERRITORY_CHANNEL_IDS_CACHE_KEY = 'territory_discord_channel_ids';

    private const TERRITORY_CHANNEL_IDS_CACHE_TTL_SECONDS = 300;

    protected $handler = WebSocketEvent::MESSAGE_CREATE;

    public function handle(Message $message, Discord $discord): void {
        if (! $this->isTerritoryChannel($message->channel_id)) {
            return;
        }

        if ($this->shouldAllow($message, $discord)) {
            return;
        }

        $message->delete()->then(null, function ($error) {
            $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;

            $this->logger()->error("Failed to delete territory channel message: {$reason}");
        });
    }

    private function isTerritoryChannel(?string $channelId): bool {
        if ($channelId === null) {
            return false;
        }

        return in_array($channelId, $this->territoryChannelIds(), true);
    }

    /**
     * @return list<string>
     */
    private function territoryChannelIds(): array {
        return Cache::remember(
            self::TERRITORY_CHANNEL_IDS_CACHE_KEY,
            self::TERRITORY_CHANNEL_IDS_CACHE_TTL_SECONDS,
            fn (): array => Territory::query()
                ->whereNotNull('discord_channel_id')
                ->pluck('discord_channel_id')
                ->all(),
        );
    }

    private function shouldAllow(Message $message, Discord $discord): bool {
        if ($message->user_id === $discord->id || $message->author?->bot) {
            return true;
        }

        // Slash command invocations use TYPE_CHAT_INPUT_COMMAND, not DEFAULT/REPLY.
        if (! in_array($message->type, [Message::TYPE_DEFAULT, Message::TYPE_REPLY], true)) {
            return true;
        }

        return $this->authorHasAdminRole($message);
    }

    private function authorHasAdminRole(Message $message): bool {
        $adminRoleId = KnownRole::Admin->getId();

        if ($adminRoleId === null || $message->member === null) {
            return false;
        }

        return $message->member->roles->has($adminRoleId);
    }
}
