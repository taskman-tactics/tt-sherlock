<?php

namespace App\Enums\Discord;

use Discord\DiscordCommandClient;
use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownRootEntity extends KnownEntity {
    public function getObject(?DiscordCommandClient $discord = null): ?Part;

    public function exists(?DiscordCommandClient $discord = null): bool;
}
