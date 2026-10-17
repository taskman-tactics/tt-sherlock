<?php

namespace App\Enums\Discord;

enum DiscordServer: string
{
    case TaskmanTactics = 'taskman-tactics';

    public function getId(): ?string
    {
        return config("discord.known.servers.{$this->value}.id");
    }
}
