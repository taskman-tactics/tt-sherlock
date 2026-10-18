<?php

namespace App\Enums\Discord;

use Discord\DiscordCommandClient;
use Discord\Parts\Guild\Guild;

/**
 * @implements KnownRootEntity<Guild>
 */
enum KnownServer: string implements KnownRootEntity {
    case TaskmanTactics = 'taskman-tactics';

    public static function tryFromId(string $id): ?self {
        return collect(self::cases())
            ->firstWhere(static fn (self $server) => $server->getId() === $id);
    }

    public static function default(): self {
        return config('discord.known.default_server');
    }

    public function getConfigKey(): string {
        return "discord.known.servers.{$this->value}";
    }

    public function getId(): ?string {
        return config($this->getConfigKey());
    }

    public function getObject(?DiscordCommandClient $discord = null): ?Guild {
        $discord ??= app('bot')->discord();

        return $discord->guilds->get('id', $this->getId());
    }

    public function exists(?DiscordCommandClient $discord = null): bool {
        return $this->getObject($discord) instanceof Guild;
    }
}
