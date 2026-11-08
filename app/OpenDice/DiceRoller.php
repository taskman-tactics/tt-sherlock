<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

use Closure;

/**
 * Injectable façade over the OpenDice port (roll / parse / totalDistribution / rollDie / rollBatch).
 *
 * @phpstan-type FaceGenerator callable(int): int
 */
class DiceRoller {
    /** @var FaceGenerator|null */
    private $rand;

    /**
     * @param  FaceGenerator|Closure|null  $rand  Optional face generator `fn (int $sides): int` in 1..$sides.
     */
    public function __construct(?callable $rand = null) {
        $this->rand = $rand;
    }

    /**
     * @param  array{
     *     advantage?: string,
     *     bonuses?: list<int|string>,
     *     rand?: FaceGenerator,
     *     tags?: iterable<mixed>
     * }  $context
     */
    public function roll(string $formula, array $context = []): RollResult {
        if ($formula === '') {
            throw new OpenDiceException('OpenDice roll requires a non-empty formula.');
        }

        return Roll::evaluate($formula, $context, $this->rand);
    }

    /**
     * @param  array{tags?: iterable<mixed>}  $opts
     */
    public function parseFormula(string $input, array $opts = []): ParsedFormula {
        return Formula::parse($input, $opts);
    }

    /**
     * Every reachable total with its Permutation count (not upstream; see {@see Distribution}).
     *
     * @param  array{advantage?: string, bonuses?: list<int|string>, tags?: iterable<mixed>}  $context
     */
    public function totalDistribution(string $formula, array $context = []): RollDistribution {
        if ($formula === '') {
            throw new OpenDiceException('OpenDice distribution requires a non-empty formula.');
        }

        return Distribution::of($formula, $context);
    }

    public function rollDie(int $sides): int {
        return Rng::rollDie($sides, $this->rand);
    }

    /**
     * Thin batch helper: loop {@see roll()} (upstream has no batch API).
     *
     * @param  list<array{formula: string, advantage?: string, bonuses?: list<int|string>, tags?: iterable<mixed>}|string>  $rolls
     * @return list<RollResult>
     */
    public function rollBatch(array $rolls): array {
        if ($rolls === []) {
            return [];
        }

        $results = [];

        foreach ($rolls as $index => $roll) {
            if (is_string($roll)) {
                $results[] = $this->roll($roll);

                continue;
            }

            if (! is_array($roll)) {
                throw new OpenDiceException(
                    "OpenDice batch roll at index {$index} requires a formula string or request array.",
                );
            }

            $formula = $roll['formula'] ?? null;

            if (! is_string($formula) || $formula === '') {
                throw new OpenDiceException(
                    "OpenDice batch roll at index {$index} requires a non-empty formula.",
                );
            }

            $context = $roll;
            unset($context['formula']);

            $results[] = $this->roll($formula, $context);
        }

        return $results;
    }
}
