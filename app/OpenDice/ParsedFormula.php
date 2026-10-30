<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

/**
 * Structured formula produced by {@see Formula::parse()}.
 *
 * @phpstan-type DiceTerm array{
 *     kind: 'dice',
 *     sign: int,
 *     count: int,
 *     sides: int,
 *     keep?: array{mode: 'kh'|'kl', n: int},
 *     bound?: array{mode: 'min'|'max', value: int, scope: 'die'|'total'},
 *     advantage?: 'advantage'|'disadvantage',
 *     explode?: true,
 *     penetrate?: true,
 *     multiplier?: int
 * }
 * @phpstan-type FlatTerm array{kind: 'flat', value: int}
 * @phpstan-type Term DiceTerm|FlatTerm
 *
 * @param  list<Term>  $terms
 */
readonly class ParsedFormula {
    /**
     * @param  list<Term>  $terms
     */
    public function __construct(
        public string $source,
        public array $terms,
        public ?string $tag = null,
    ) {}
}
