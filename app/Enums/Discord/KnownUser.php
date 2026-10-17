<?php

namespace App\Enums\Discord;

enum KnownUser: string {
    case Alan = 'alan';
    case Phapha = 'phapha';
    case Keltic = 'keltic';

    public function getConfigKey(): string {
        return "discord.known.users.{$this->value}";
    }

    public function getId(): ?string {
        return config($this->getConfigKey());
    }

    public function getMention(): string {
        return "<@{$this->getId()}>";
    }
}
