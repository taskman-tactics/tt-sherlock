<?php

namespace App\Enums\Discord;

use Discord\Parts\Guild\Role;
use Illuminate\Support\Arr;

/**
 * @implements KnownServerEntity<Role>
 */
enum KnownRole: string implements KnownServerEntity {
    case Admin = 'admin';
    case TechMaster = 'tech-master';

    case TeamBandos = 'team-bandos';
    case TeamSaradomin = 'team-saradomin';
    case TeamZamorak = 'team-zamorak';
    case TeamArmadyl = 'team-armadyl';

    case Captain = 'captain';
    case Lieutenant = 'lieutenant';
    case Tasker = 'tasker';
    case Contestant = 'contestant';

    /**
     * @return list<self>
     */
    public static function teams(): array {
        return [
            self::TeamBandos,
            self::TeamSaradomin,
            self::TeamZamorak,
            self::TeamArmadyl,
        ];
    }

    public static function tryFromId(string $id): ?self {
        return collect(self::cases())
            ->firstWhere(static fn (self $role) => $role->getId() === $id);
    }

    public function getConfigKey(): string {
        return "taskman-tactics.roles.{$this->value}";
    }

    public function getId(): ?string {
        $config = config($this->getConfigKey());

        return is_string($config) ? $config : Arr::get($config, 'id');
    }

    public function getServer(): KnownServer {
        $config = config($this->getConfigKey());

        return is_string($config) ? KnownServer::default() : Arr::get($config, 'server');
    }

    public function getObjectInServer(): ?Role {
        $guild = $this->getServer()->getObject();

        return $guild?->roles->get('id', $this->getId());
    }

    public function existsInServer(): bool {
        return $this->getObjectInServer() instanceof Role;
    }

    public function getMention(): string {
        return "<@&{$this->getId()}>";
    }
}
