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

        $dice = [];
        $modifiers = [];
        $modifier = 0;
        $total = 0;

        foreach ($terms as $term) {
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
     * @param  list<RecordedValue>  $results
     * @param  array{mode: 'kh'|'kl', n: int}|null  $keep
     * @return list<RecordedValue>
     */
    private static function keptDice(array $results, ?array $keep): array {
        if ($keep === null) {
            return $results;
        }

        $indexed = [];

        foreach ($results as $index => $result) {
            $indexed[] = ['result' => $result, 'index' => $index];
        }

        usort(
            $indexed,
            static function (array $a, array $b) use ($keep): int {
                $cmp = $b['result']->value <=> $a['result']->value;

                if ($cmp !== 0) {
                    return $cmp;
                }

                return $keep['mode'] === 'kh'
                    ? $a['index'] <=> $b['index']
                    : $b['index'] <=> $a['index'];
            },
        );

        $n = min($keep['n'], count($results));
        $selected = $keep['mode'] === 'kh'
            ? array_slice($indexed, 0, $n)
            : array_slice($indexed, count($results) - $n);

        return array_map(static fn (array $row): RecordedValue => $row['result'], $selected);
    }

    /**
     * @param  list<RecordedValue>  $rolled
     * @param  array{mode: 'min'|'max', value: int, scope: 'die'|'total'}  $bound
     * @return array{results: list<RecordedValue>, kept: list<RecordedValue>}
     */
    private static function applyBound(array $rolled, array $bound): array {
        if ($bound['scope'] === 'total') {
            $sum = 0;

            foreach ($rolled as $result) {
                $sum += $result->value;
            }

            $boundResult = new RecordedValue($bound['value'], 'bound');
            $diceWin = $bound['mode'] === 'min' ? $sum >= $bound['value'] : $sum <= $bound['value'];

            return [
                'results' => [...$rolled, $boundResult],
                'kept' => $diceWin ? [...$rolled] : [$boundResult],
            ];
        }

        $results = [];
        $kept = [];

        foreach ($rolled as $dieResult) {
            $boundResult = new RecordedValue($bound['value'], 'bound');
            $results[] = $dieResult;
            $results[] = $boundResult;
            $dieWins = $bound['mode'] === 'min'
                ? $dieResult->value >= $bound['value']
                : $dieResult->value <= $bound['value'];
            $kept[] = $dieWins ? $dieResult : $boundResult;
        }

        return ['results' => $results, 'kept' => $kept];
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

        $rolledValues = array_map(
            static fn (int $value): RecordedValue => new RecordedValue($value, 'die'),
            $rolled,
        );

        $bounded = isset($term['bound']) ? self::applyBound($rolledValues, $term['bound']) : null;
        $results = $bounded['results'] ?? $rolledValues;
        $kept = $bounded['kept'] ?? self::keptDice($rolledValues, $term['keep'] ?? null);

        $keptIds = [];

        foreach ($kept as $item) {
            $keptIds[spl_object_id($item)] = true;
        }

        $keptValues = array_map(static fn (RecordedValue $r): int => $r->value, $kept);
        $sum = array_sum($keptValues);
        $multiplier = (int) ($term['multiplier'] ?? 1);
        $sole = count($kept) === 1 && $kept[0]->origin === 'die' ? $kept[0]->value : null;
        $sign = (int) $term['sign'];

        return [
            'sides' => (int) $term['sides'],
            'sign' => $sign,
            'results' => array_map(static fn (RecordedValue $r): int => $r->value, $results),
            'keptFlags' => array_map(
                static fn (RecordedValue $r): bool => isset($keptIds[spl_object_id($r)]),
                $results,
            ),
            'kept' => $keptValues,
            'advantageState' => $term['advantage'] ?? 'normal',
            'multiplier' => $multiplier,
            'total' => $sign * $sum * $multiplier,
            'naturalHigh' => $sole === (int) $term['sides'],
            'naturalLow' => $sole === 1,
        ];
    }

    private static function isSafeInteger(int $value): bool {
        return $value <= Formula::MAX_SAFE_INTEGER && $value >= -Formula::MAX_SAFE_INTEGER;
    }
}
