<?php

namespace App\Enums\Discord;

enum DiscordRole: string
{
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
    public static function teams(): array
    {
        return [
            self::TeamBandos,
            self::TeamSaradomin,
            self::TeamZamorak,
            self::TeamArmadyl,
        ];
    }

    public function getId(DiscordServer $server = DiscordServer::TaskmanTactics): ?string
    {
        return config("discord.known.servers.{$server->value}.roles.{$this->value}");
    }

    public function getMention(DiscordServer $server = DiscordServer::TaskmanTactics): string
    {
        return "<@&{$this->getId($server)}>";
    }
}
