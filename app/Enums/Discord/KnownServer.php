<?php

namespace App\Enums\Discord;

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
        return config('taskman-tactics.default_server');
    }

    public function getConfigKey(): string {
        return "taskman-tactics.servers.{$this->value}";
    }

    public function getId(): ?string {
        return config($this->getConfigKey());
    }

    public function getObject(): ?Guild {
        $discord = app('bot')->discord();

        return $discord->guilds->get('id', $this->getId());
    }

    public function exists(): bool {
        return $this->getObject() instanceof Guild;
    }
}
