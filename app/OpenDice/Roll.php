<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

/**
 * Parse a formula, apply context, roll each term, report the working.
 *
 * @phpstan-import-type Term from ParsedFormula
 * @phpstan-import-type DiceTerm from ParsedFormula
 *
 * @phpstan-type FaceGenerator callable(int): int
 * @phpstan-type DieGroup array{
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
 * }
 */
final class Roll {
    private const MAX_BONUSES = 100;

    /**
     * @param  array{
     *     advantage?: string,
     *     bonuses?: list<int|string>,
     *     rand?: FaceGenerator,
     *     tags?: iterable<mixed>
     * }  $ctx
     * @param  FaceGenerator|null  $defaultRand
     */
    public static function evaluate(string $formula, array $ctx = [], ?callable $defaultRand = null): RollResult {
        $rand = $ctx['rand'] ?? $defaultRand;
        $parsed = self::resolve($formula, $ctx);

        $dice = [];
        $modifiers = [];
        $modifier = 0;
        $total = 0;

        foreach ($parsed->terms as $term) {
            if (($term['kind'] ?? null) === 'flat') {
                $value = (int) $term['value'];
                $modifiers[] = $value;
                $modifier += $value;
                $total += $value;

                continue;
            }

            $group = self::rollGroup($term, $rand);
            $total += $group['total'];
            $dice[] = $group;
        }

        return new RollResult(
            formula: $parsed->source,
            dice: $dice,
            modifier: $modifier,
            modifiers: $modifiers,
            total: $total,
            tag: $parsed->tag,
        );
    }

    /**
     * Parse a formula and fold the roll context (advantage, bonuses) into its terms.
     *
     * @param  array{advantage?: string, bonuses?: list<int|string>, tags?: iterable<mixed>}  $ctx
     */
    public static function resolve(string $formula, array $ctx = []): ParsedFormula {
        $parsed = Formula::parse($formula, ['tags' => $ctx['tags'] ?? null]);
        $terms = $parsed->terms;

        $advantage = $ctx['advantage'] ?? null;

        if (
            $advantage !== null
            && $advantage !== 'normal'
            && $advantage !== 'advantage'
            && $advantage !== 'disadvantage'
        ) {
            throw new OpenDiceException(
                'Roll context advantage must be normal, advantage or disadvantage',
            );
        }

        if ($advantage === 'advantage' || $advantage === 'disadvantage') {
            $terms = self::applyAdvantage($terms, $advantage);
        }

        if (isset($ctx['bonuses']) && $ctx['bonuses'] !== []) {
            if (count($ctx['bonuses']) > self::MAX_BONUSES) {
                throw new OpenDiceException(
                    'A roll may carry at most '.self::MAX_BONUSES
                    .' bonuses, but this one has '.count($ctx['bonuses']),
                );
            }

            $terms = [...$terms, ...self::bonusTerms($ctx['bonuses'])];
            Formula::assertRollable($terms);
        }

        return new ParsedFormula(
            source: $parsed->source,
            terms: $terms,
            tag: $parsed->tag,
        );
    }

    /**
     * Apply a dice group's keep rule or bound to faces already rolled for it.
     *
     * @param  DiceTerm  $term
     * @param  list<int>  $faces
     * @return array{results: list<int>, keptFlags: list<bool>, kept: list<int>, soleDie: int|null}
     */
    public static function selectKept(array $term, array $faces): array {
        if (isset($term['bound'])) {
            return self::applyBound($faces, $term['bound']);
        }

        $keep = $term['keep'] ?? null;

        if ($keep === null) {
            return [
                'results' => $faces,
                'keptFlags' => array_fill(0, count($faces), true),
                'kept' => $faces,
                'soleDie' => count($faces) === 1 ? $faces[0] : null,
            ];
        }

        $flags = array_fill(0, count($faces), false);
        $kept = [];

        foreach (self::keepIndices($faces, $keep) as $index) {
            $flags[$index] = true;
            $kept[] = $faces[$index];
        }

        return [
            'results' => $faces,
            'keptFlags' => $flags,
            'kept' => $kept,
            'soleDie' => count($kept) === 1 ? $kept[0] : null,
        ];
    }

    /**
     * @param  array{results: list<int>, kept: list<int>, keptFlags?: list<bool>}  $group
     * @return list<bool>
     */
    public static function keptFlags(array $group): array {
        if (isset($group['keptFlags']) && is_array($group['keptFlags'])) {
            return array_values($group['keptFlags']);
        }

        return self::matchKept($group['results'] ?? [], $group['kept'] ?? []);
    }

    /**
     * @return DieGroup|null
     */
    public static function soleDieGroup(RollResult $result): ?array {
        return count($result->dice) === 1 ? $result->dice[0] : null;
    }

    /**
     * @param  list<Term>  $terms
     * @return list<Term>
     */
    private static function applyAdvantage(array $terms, string $advantage): array {
        $dice = array_values(array_filter(
            $terms,
            static fn (array $term): bool => ($term['kind'] ?? null) === 'dice',
        ));

        if (count($dice) !== 1) {
            throw new OpenDiceException(
                'Roll context requires exactly one dice group for advantage or disadvantage',
            );
        }

        $target = $dice[0];

        if ((int) $target['count'] < 2) {
            throw new OpenDiceException(
                'Roll context needs at least 2 dice for advantage or disadvantage',
            );
        }

        if (isset($target['advantage'])) {
            if ($target['advantage'] === $advantage) {
                return $terms;
            }

            throw new OpenDiceException('Roll context conflicts with the dice group advantage state');
        }

        if (isset($target['keep'])) {
            throw new OpenDiceException("Roll context cannot combine {$advantage} with a keep rule");
        }

        if (isset($target['bound'])) {
            throw new OpenDiceException("Roll context cannot combine {$advantage} with a bound");
        }

        if (! empty($target['explode'])) {
            throw new OpenDiceException("Roll context cannot combine {$advantage} with an explosion");
        }

        return array_map(
            static function (array $term) use ($advantage): array {
                if (($term['kind'] ?? null) !== 'dice') {
                    return $term;
                }

                $updated = $term;
                $updated['keep'] = [
                    'mode' => $advantage === 'advantage' ? 'kh' : 'kl',
                    'n' => 1,
                ];
                $updated['advantage'] = $advantage;

                return $updated;
            },
            $terms,
        );
    }

    /**
     * @param  list<int|string>  $bonuses
     * @return list<Term>
     */
    private static function bonusTerms(array $bonuses): array {
        $terms = [];

        foreach ($bonuses as $b) {
            if (! is_int($b)) {
                foreach (Formula::parse((string) $b)->terms as $term) {
                    $terms[] = $term;
                }

                continue;
            }

            if (! self::isSafeInteger($b)) {
                throw new OpenDiceException(
                    "A numeric bonus must be a whole number that stays exact, got {$b}",
                );
            }

            $terms[] = ['kind' => 'flat', 'value' => $b];
        }

        return $terms;
    }

    /**
     * @param  FaceGenerator|null  $rand
     * @return list<int>
     */
    private static function explodeDie(int $sides, ?callable $rand, bool $penetrate = false): array {
        $face = Rng::rollDie($sides, $rand);
        $chain = [$face];

        if ($sides < 2) {
            return $chain;
        }

        while ($face === $sides && count($chain) <= Formula::MAX_EXPLOSIONS) {
            $face = Rng::rollDie($sides, $rand);
            $chain[] = $penetrate ? $face - 1 : $face;
        }

        return $chain;
    }

    /**
     * Indices of the kept faces, in upstream's kept order (highest value first).
     *
     * @param  list<int>  $faces
     * @param  array{mode: 'kh'|'kl', n: int}  $keep
     * @return list<int>
     */
    private static function keepIndices(array $faces, array $keep): array {
        $order = array_keys($faces);

        usort(
            $order,
            static function (int $a, int $b) use ($faces, $keep): int {
                $cmp = $faces[$b] <=> $faces[$a];

                if ($cmp !== 0) {
                    return $cmp;
                }

                return $keep['mode'] === 'kh' ? $a <=> $b : $b <=> $a;
            },
        );

        $n = min($keep['n'], count($faces));

        return $keep['mode'] === 'kh'
            ? array_slice($order, 0, $n)
            : array_slice($order, count($faces) - $n);
    }

    /**
     * @param  list<int>  $faces
     * @param  array{mode: 'min'|'max', value: int, scope: 'die'|'total'}  $bound
     * @return array{results: list<int>, keptFlags: list<bool>, kept: list<int>, soleDie: int|null}
     */
    private static function applyBound(array $faces, array $bound): array {
        if ($bound['scope'] === 'total') {
            $sum = array_sum($faces);
            $diceWin = $bound['mode'] === 'min' ? $sum >= $bound['value'] : $sum <= $bound['value'];

            return [
                'results' => [...$faces, $bound['value']],
                'keptFlags' => [...array_fill(0, count($faces), $diceWin), ! $diceWin],
                'kept' => $diceWin ? $faces : [$bound['value']],
                'soleDie' => $diceWin && count($faces) === 1 ? $faces[0] : null,
            ];
        }

        $results = [];
        $flags = [];
        $kept = [];
        $soleDie = null;

        foreach ($faces as $face) {
            $dieWins = $bound['mode'] === 'min' ? $face >= $bound['value'] : $face <= $bound['value'];
            $results[] = $face;
            $results[] = $bound['value'];
            $flags[] = $dieWins;
            $flags[] = ! $dieWins;
            $kept[] = $dieWins ? $face : $bound['value'];
            $soleDie = $dieWins ? $face : null;
        }

        return [
            'results' => $results,
            'keptFlags' => $flags,
            'kept' => $kept,
            'soleDie' => count($kept) === 1 ? $soleDie : null,
        ];
    }

    /**
     * @param  list<int>  $results
     * @param  list<int>  $kept
     * @return list<bool>
     */
    private static function matchKept(array $results, array $kept): array {
        $pool = $kept;

        return array_map(static function (int $value) use (&$pool): bool {
            $i = array_search($value, $pool, true);

            if ($i === false) {
                return false;
            }

            array_splice($pool, (int) $i, 1);

            return true;
        }, $results);
    }

    /**
     * @param  DiceTerm  $term
     * @param  FaceGenerator|null  $rand
     * @return DieGroup
     */
    private static function rollGroup(array $term, ?callable $rand): array {
        $rolled = [];

        for ($i = 0; $i < (int) $term['count']; $i++) {
            if (! empty($term['explode'])) {
                foreach (self::explodeDie((int) $term['sides'], $rand, ! empty($term['penetrate'])) as $face) {
                    $rolled[] = $face;
                }
            } else {
                $rolled[] = Rng::rollDie((int) $term['sides'], $rand);
            }
        }

        $selection = self::selectKept($term, $rolled);
        $multiplier = (int) ($term['multiplier'] ?? 1);
        $sign = (int) $term['sign'];

        return [
            'sides' => (int) $term['sides'],
            'sign' => $sign,
            'results' => $selection['results'],
            'keptFlags' => $selection['keptFlags'],
            'kept' => $selection['kept'],
            'advantageState' => $term['advantage'] ?? 'normal',
            'multiplier' => $multiplier,
            'total' => $sign * array_sum($selection['kept']) * $multiplier,
            'naturalHigh' => $selection['soleDie'] === (int) $term['sides'],
            'naturalLow' => $selection['soleDie'] === 1,
        ];
    }

    private static function isSafeInteger(int $value): bool {
        return $value <= Formula::MAX_SAFE_INTEGER && $value >= -Formula::MAX_SAFE_INTEGER;
    }
}
