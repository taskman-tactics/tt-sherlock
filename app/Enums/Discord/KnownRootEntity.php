<?php

namespace App\Enums\Discord;

use Discord\Discord;
use Discord\Parts\Part;

/**
 * @template T of Part
 */
interface KnownRootEntity extends KnownEntity {
    public function getObject(?Discord $discord = null): ?Part;

    public function exists(?Discord $discord = null): bool;
}
