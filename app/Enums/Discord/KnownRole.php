<?php

namespace App\Enums\Discord;

enum KnownRole: string {
    case Admin = 'admin';
    case TechMaster = 'tech-master';

    case TeamBandos = 'team-bandos';
    case TeamSaradomin = 'team-saradomin';
    case TeamZamorak = 'team-zamorak';
    case TeamArmadyl = 'team-armadyl';

    case Captain = 'captain';
    case Delegate = 'delegate';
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

    public function getConfigKey(KnownServer $server = KnownServer::TaskmanTactics): string {
        return "discord.known.servers.{$server->value}.roles.{$this->value}";
    }

    public function getId(KnownServer $server = KnownServer::TaskmanTactics): ?string {
        return config($this->getConfigKey($server));
    }

    public function getMention(KnownServer $server = KnownServer::TaskmanTactics): string {
        return "<@&{$this->getId($server)}>";
    }
}
