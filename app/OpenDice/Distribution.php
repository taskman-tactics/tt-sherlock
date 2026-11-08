<?php

// SPDX-License-Identifier: MIT
// Distribution helper (not part of upstream OpenDice).

namespace App\OpenDice;

use Illuminate\Support\Facades\Cache;

/**
 * Exact Roll Distribution: every face tuple of each dice group is enumerated, then group
 * totals are combined by multiplying their Permutation counts.
 *
 * @phpstan-import-type Term from ParsedFormula
 * @phpstan-import-type DiceTerm from ParsedFormula
 */
final class Distribution {
    private const CACHE_PREFIX = 'open-dice:distribution:v1:';

    /**
     * @param  array{advantage?: string, bonuses?: list<int|string>, tags?: iterable<mixed>, rand?: mixed}  $ctx
     */
    public static function of(string $formula, array $ctx = []): RollDistribution {
        unset($ctx['rand']);

        $terms = Roll::resolve($formula, $ctx)->terms;

        return Cache::remember(
            self::CACHE_PREFIX.sha1(serialize($terms)),
            (int) config('open-dice.distribution_cache_ttl'),
            static fn (): RollDistribution => self::fromTerms($terms),
        );
    }

    /**
     * Distribution of the sum of independent rolls. With no rolls, the single total 0.
     */
    public static function combine(RollDistribution ...$distributions): RollDistribution {
        $counts = [0 => 1];
        $permutations = 1;

        foreach ($distributions as $distribution) {
            $permutations = self::permutationProduct($permutations, $distribution->totalPermutations);
            $counts = self::convolve($counts, self::countsOf($distribution));
        }

        return self::build($counts, $permutations);
    }

    /**
     * Multiply Permutation counts, refusing products above `open-dice.max_total_permutations`.
     */
    public static function permutationProduct(int ...$counts): int {
        $max = (int) config('open-dice.max_total_permutations');
        $product = 1;

        foreach ($counts as $count) {
            if ($count > 0 && $product > intdiv($max, $count)) {
                throw new OpenDiceException(
                    "A Roll Distribution may cover at most {$max} permutations",
                );
            }

            $product *= $count;
        }

        return $product;
    }

    /**
     * @param  list<Term>  $terms
     */
    private static function fromTerms(array $terms): RollDistribution {
        $dice = array_values(array_filter(
            $terms,
            static fn (array $term): bool => ($term['kind'] ?? null) === 'dice',
        ));

        $permutations = self::permutationProduct(...array_map(self::groupPermutations(...), $dice));
        $counts = [0 => 1];

        foreach ($terms as $term) {
            $counts = self::convolve(
                $counts,
                ($term['kind'] ?? null) === 'flat' ? [(int) $term['value'] => 1] : self::groupCounts($term),
            );
        }

        return self::build($counts, $permutations);
    }

    /**
     * @param  DiceTerm  $term
     */
    private static function groupPermutations(array $term): int {
        if (! empty($term['explode'])) {
            throw new OpenDiceException('A Roll Distribution cannot enumerate exploding dice');
        }

        $count = (int) $term['count'];
        $sides = (int) $term['sides'];
        $max = (int) config('open-dice.max_group_permutations');
        $permutations = 1;

        for ($i = 0; $i < $count; $i++) {
            if ($permutations > intdiv($max, $sides)) {
                throw new OpenDiceException(
                    "A Roll Distribution may enumerate at most {$max} permutations per dice group, "
                    ."but {$count}d{$sides} has more",
                );
            }

            $permutations *= $sides;
        }

        return $permutations;
    }

    /**
     * @param  DiceTerm  $term
     * @return array<int, int>
     */
    private static function groupCounts(array $term): array {
        $count = (int) $term['count'];
        $sides = (int) $term['sides'];
        $factor = (int) $term['sign'] * (int) ($term['multiplier'] ?? 1);

        if ($count === 0) {
            return [0 => 1];
        }

        $selects = isset($term['keep']) || isset($term['bound']);
        $faces = array_fill(0, $count, 1);
        $sum = $count;
        $counts = [];

        while (true) {
            $total = $factor * ($selects ? array_sum(Roll::selectKept($term, $faces)['kept']) : $sum);
            $counts[$total] = ($counts[$total] ?? 0) + 1;

            $i = 0;

            while ($i < $count && $faces[$i] === $sides) {
                $faces[$i] = 1;
                $sum -= $sides - 1;
                $i++;
            }

            if ($i === $count) {
                break;
            }

            $faces[$i]++;
            $sum++;
        }

        return $counts;
    }

    /**
     * @param  array<int, int>  $a
     * @param  array<int, int>  $b
     * @return array<int, int>
     */
    private static function convolve(array $a, array $b): array {
        $result = [];

        foreach ($a as $totalA => $countA) {
            foreach ($b as $totalB => $countB) {
                $total = $totalA + $totalB;
                $result[$total] = ($result[$total] ?? 0) + $countA * $countB;
            }
        }

        return $result;
    }

    /**
     * @return array<int, int>
     */
    private static function countsOf(RollDistribution $distribution): array {
        $counts = [];

        foreach ($distribution->outcomes as $outcome) {
            $counts[$outcome->total] = $outcome->permutationCount;
        }

        return $counts;
    }

    /**
     * @param  array<int, int>  $counts
     */
    private static function build(array $counts, int $permutations): RollDistribution {
        ksort($counts);

        $outcomes = [];

        foreach ($counts as $total => $permutationCount) {
            $outcomes[] = new RollOutcome(
                total: $total,
                permutationCount: $permutationCount,
                probability: $permutationCount / $permutations,
            );
        }

        return new RollDistribution(
            totalPermutations: $permutations,
            outcomes: $outcomes,
            minRoll: (int) array_key_first($counts),
        );
    }
}
