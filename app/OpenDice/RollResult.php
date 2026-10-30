<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

/**
 * Result shape matches Rollful/OpenDice HTTP JSON fields used by combat + game_events.
 *
 * @param  list<array{
 *     sides: int,
 *     sign: int,
 *     results: list<int>,
 *     keptFlags: list<bool>,
 *     kept: list<int>,
 *     advantageState: string,
 *     multiplier: int,
 *     total: int,
 *     naturalHigh: bool,
 *     naturalLow: bool
 * }>  $dice
 * @param  list<int>  $modifiers
 */
readonly class RollResult {
    /**
     * @param  list<array<string, mixed>>  $dice
     * @param  list<int>  $modifiers
     */
    public function __construct(
        public string $formula,
        public array $dice,
        public int $modifier,
        public array $modifiers,
        public int $total,
        public ?string $tag = null,
    ) {}
}
