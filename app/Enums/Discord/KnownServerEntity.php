<?php

namespace App\Enums\Discord;

use Discord\DiscordCommandClient;
use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownServerEntity extends KnownEntity {
    public function getServer(): KnownServer;

    /**
     * @return ?T
     */
    public function getObjectInServer(?DiscordCommandClient $discord = null): ?Part;

    public function existsInServer(?DiscordCommandClient $discord = null): bool;

    public function getMention(): string;
}
