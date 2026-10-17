<?php

namespace App\Enums\Discord;

enum KnownServer: string {
    case TaskmanTactics = 'taskman-tactics';

    public function getConfigKey(): string {
        return "discord.known.servers.{$this->value}.id";
    }

    public function getId(): ?string {
        return config($this->getConfigKey());
    }
}
