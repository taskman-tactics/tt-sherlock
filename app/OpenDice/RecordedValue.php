<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

/** @internal Identity-bearing value so keep/bound flags match upstream object equality. */
final class RecordedValue {
    public function __construct(
        public readonly int $value,
        public readonly string $origin,
    ) {}
}
