<?php

namespace App\Enums\Discord;

use Discord\Discord;
use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownServerEntity extends KnownEntity {
    public function getServer(): KnownServer;

    /**
     * @return ?T
     */
    public function getObjectInServer(?Discord $discord = null): ?Part;

    public function existsInServer(?Discord $discord = null): bool;

    public function getMention(): string;
}
