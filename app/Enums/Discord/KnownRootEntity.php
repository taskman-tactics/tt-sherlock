<?php

namespace App\Enums\Discord;

use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownRootEntity extends KnownEntity {
    public function getObject(): ?Part;

    public function exists(): bool;
}
