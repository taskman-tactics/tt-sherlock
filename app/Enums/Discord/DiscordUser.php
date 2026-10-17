<?php

namespace App\Enums\Discord;

enum DiscordUser: string
{
    case Alan = 'alan';
    case Phapha = 'phapha';
    case Keltic = 'keltic';

    public function getId(): ?string
    {
        return config("discord.known.users.{$this->value}");
    }

    public function getMention(): string
    {
        return "<@{$this->getId()}>";
    }
}
