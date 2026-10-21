<?php

namespace App\Enums\Discord;

use BackedEnum;

/**
 * @extends BackedEnum<string>
 */
interface KnownEntity extends BackedEnum {
    public static function tryFromId(string $id): ?KnownEntity;

    public function getConfigKey(): string;

    public function getId(): ?string;
}
