<?php

namespace App\Enums\Discord;

use Discord\DiscordCommandClient;
use Discord\Parts\User\Member;
use Discord\Parts\User\User;
use Illuminate\Support\Arr;

/**
 * @implements KnownRootEntity<User>
 * @implements KnownServerEntity<Member>
 */
enum KnownUser: string implements KnownRootEntity, KnownServerEntity {
    case Alan = 'alan';
    case Phapha = 'phapha';
    case Keltic = 'keltic';

    public static function tryFromId(string $id): ?self {
        return collect(self::cases())
            ->firstWhere(static fn (self $user) => $user->getId() === $id);
    }

    public function getConfigKey(): string {
        return "discord.known.users.{$this->value}";
    }

    public function getId(): ?string {
        $config = config($this->getConfigKey());

        return is_string($config) ? $config : Arr::get($config, 'id');
    }

    public function getServer(): KnownServer {
        $config = config($this->getConfigKey());

        return is_string($config) ? KnownServer::default() : Arr::get($config, 'server');
    }

    public function getObject(?DiscordCommandClient $discord = null): ?User {
        $discord ??= app('bot')->discord();

        return $discord->users->get('id', $this->getId());
    }

    public function exists(?DiscordCommandClient $discord = null): bool {
        return $this->getObject($discord) instanceof User;
    }

    public function getObjectInServer(?DiscordCommandClient $discord = null): ?Member {
        $guild = $this->getServer()->getObject($discord);

        return $guild?->members->get('id', $this->getId());
    }

    public function existsInServer(?DiscordCommandClient $discord = null): bool {
        return $this->getObjectInServer($discord) instanceof Member;
    }

    public function getMention(): string {
        return "<@{$this->getId()}>";
    }
}
