<?php

namespace App\Enums\Discord;

use Discord\DiscordCommandClient;
use Discord\Parts\Channel\Channel;
use Illuminate\Support\Arr;

/**
 * @implements KnownServerEntity<Channel>
 */
enum KnownChannel: string implements KnownServerEntity {
    case TechWarnings = 'tech-warnings';

    public static function tryFromId(string $id): ?self {
        return collect(self::cases())
            ->firstWhere(static fn (self $channel) => $channel->getId() === $id);
    }

    public function getConfigKey(): string {
        return "discord.known.channels.{$this->value}";
    }

    public function getId(): ?string {
        $config = config($this->getConfigKey());

        return is_string($config) ? $config : Arr::get($config, 'id');
    }

    public function getServer(): KnownServer {
        $config = config($this->getConfigKey());

        return is_string($config) ? KnownServer::default() : Arr::get($config, 'server');
    }

    public function getObjectInServer(?DiscordCommandClient $discord = null): ?Channel {
        $guild = $this->getServer()->getObject($discord);

        return $guild?->channels->get('id', $this->getId());
    }

    public function existsInServer(?DiscordCommandClient $discord = null): bool {
        return $this->getObjectInServer($discord) instanceof Channel;
    }

    public function getMention(?KnownServer $server = null): string {
        return "<#{$this->getId()}>";
    }
}
