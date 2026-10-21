<?php

namespace App\Enums\Discord;

use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownServerEntity extends KnownEntity {
    public function getServer(): KnownServer;

    /**
     * @return ?T
     */
    public function getObjectInServer(): ?Part;

    public function existsInServer(): bool;

    public function getMention(): string;
}
