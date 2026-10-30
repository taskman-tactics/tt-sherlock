<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)
//
// RNG divergence from upstream: production uses PHP random_int(1, $sides)
// (already unbiased CSPRNG) instead of uint32 words + rejection sampling.
// Optional $rand is a face generator fn(int $sides): int in 1..$sides.

namespace App\OpenDice;

/**
 * @phpstan-type FaceGenerator callable(int): int
 */
final class Rng {
    /**
     * The most faces one draw can address (matches upstream MAX_SIDES = 2^32).
     */
    public const MAX_SIDES = 4_294_967_296;

    /**
     * Roll a fair die in [1, sides].
     *
     * @param  FaceGenerator|null  $rand
     */
    public static function rollDie(int $sides, ?callable $rand = null): int {
        if ($sides < 1 || $sides > self::MAX_SIDES) {
            throw new OpenDiceException(
                'rollDie: sides must be a whole number from 1 to '.self::MAX_SIDES.", got {$sides}",
            );
        }

        if ($rand === null) {
            return random_int(1, $sides);
        }

        $face = $rand($sides);

        if (! is_int($face) || $face < 1 || $face > $sides) {
            throw new OpenDiceException(
                "rollDie: random source must return a whole number from 1 to {$sides}, got "
                .(is_int($face) ? (string) $face : get_debug_type($face)),
            );
        }

        return $face;
    }
}
