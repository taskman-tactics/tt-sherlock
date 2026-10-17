<?php

namespace App\Enums\Discord;

enum DiscordChannel: string
{
    case TechWarnings = 'tech-warnings';

    public function getId(DiscordServer $server = DiscordServer::TaskmanTactics): ?string
    {
        return config("discord.known.servers.{$server->value}.channels.{$this->value}");
    }

    public function getMention(DiscordServer $server = DiscordServer::TaskmanTactics): string
    {
        return "<#{$this->getId($server)}>";
    }
}
