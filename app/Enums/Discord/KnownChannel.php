<?php

namespace App\Enums\Discord;

enum KnownChannel: string {
    case TechWarnings = 'tech-warnings';

    public function getConfigKey(KnownServer $server = KnownServer::TaskmanTactics): string {
        return "discord.known.servers.{$server->value}.channels.{$this->value}";
    }

    public function getId(KnownServer $server = KnownServer::TaskmanTactics): ?string {
        return config($this->getConfigKey($server));
    }

    public function getMention(KnownServer $server = KnownServer::TaskmanTactics): string {
        return "<#{$this->getId($server)}>";
    }
}
