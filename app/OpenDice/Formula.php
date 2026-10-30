<?php

// SPDX-License-Identifier: MIT
// Copyright (C) 2026 Nicola Mustone
// PHP port of https://github.com/SirDarcanos/opendice (opendice@2.0.0)

namespace App\OpenDice;

/**
 * Formula grammar → structured terms for {@see Roll}.
 *
 * @phpstan-import-type Term from ParsedFormula
 * @phpstan-import-type DiceTerm from ParsedFormula
 */
final class Formula {
    /** Longest raw formula input accepted. */
    public const MAX_FORMULA_LENGTH = 1000;

    /** Most dice one roll may ask for. */
    public const MAX_DICE = 1000;

    /** How many times one die may explode (plus the first face). */
    public const MAX_EXPLOSIONS = 100;

    /** Most recognised tag entries one parse may inspect. */
    private const MAX_TAGS = 100;

    /** Same ceiling upstream uses (Number.MAX_SAFE_INTEGER). */
    public const MAX_SAFE_INTEGER = 9_007_199_254_740_991;

    private const BOUND_SUFFIX = '/^(total)?(min|max)(\d+)$/';

    private const TAG = '/^[a-z]+$/';

    private const FORBIDDEN_CHARACTER = '/[^a-z0-9+\-! ]/i';

    private const FORMULA_CHARACTERS = '/[^a-z0-9+\-! ]/i';

    /**
     * @param  array{tags?: iterable<mixed>}  $opts
     */
    public static function parse(string $input, array $opts = []): ParsedFormula {
        if (strlen($input) > self::MAX_FORMULA_LENGTH) {
            throw new OpenDiceException(
                'Dice formula is too long: '.strlen($input)
                .' characters, the limit is '.self::MAX_FORMULA_LENGTH,
            );
        }

        $source = trim($input);

        if (preg_match(self::FORBIDDEN_CHARACTER, $source, $stray) === 1) {
            $point = strtoupper(str_pad(dechex(mb_ord($stray[0])), 4, '0', STR_PAD_LEFT));

            throw new OpenDiceException(
                'A dice formula may only contain letters, digits, spaces, "+", "-" and "!", but this one has U+'.$point,
            );
        }

        $expr = strtolower($source);
        $tags = self::recognisedTags($opts['tags'] ?? null);

        $tag = null;
        if (preg_match('/\s([a-z]+)$/', $expr, $tagMatch) === 1 && isset($tags[$tagMatch[1]])) {
            $tag = $tagMatch[1];
            $expr = substr($expr, 0, -strlen($tagMatch[0]));
        }

        $expr = preg_replace('/\s+/', '', $expr) ?? '';

        if ($expr === '') {
            throw new OpenDiceException('Empty dice formula: "'.self::excerpt($source).'"');
        }

        $terms = [];
        $pos = 0;
        $length = strlen($expr);
        $pattern = '/\A([+-]?)(?:(\d*)d(\d+)(adv|dis|kh\d*|kl\d*|totalmin\d+|totalmax\d+|min\d+|max\d+|!p?)?(x\d+)?|(\d+))/';

        while ($pos < $length) {
            $slice = substr($expr, $pos);

            if (preg_match($pattern, $slice, $m) !== 1) {
                throw new OpenDiceException(
                    'Cannot parse "'.self::excerpt($source).'" near "'.self::excerpt($slice).'"',
                );
            }

            $sign = ($m[1] ?? '') === '-' ? -1 : 1;

            if (($m[6] ?? '') !== '') {
                $terms[] = [
                    'kind' => 'flat',
                    'value' => $sign * self::exactInteger($m[6], 'modifier'),
                ];
            } else {
                $terms[] = self::diceTerm(
                    $sign,
                    $m[2] ?? '',
                    $m[3] ?? '',
                    ($m[4] ?? '') !== '' ? $m[4] : null,
                    ($m[5] ?? '') !== '' ? $m[5] : null,
                );
            }

            $pos += strlen($m[0]);
        }

        self::assertRollable($terms);

        return new ParsedFormula(
            source: $source,
            terms: $terms,
            tag: $tag,
        );
    }

    /**
     * @param  list<Term>  $terms
     */
    public static function assertRollable(array $terms): void {
        $count = 0;

        foreach ($terms as $term) {
            if (($term['kind'] ?? null) === 'dice') {
                $count += (int) $term['count'];
            }
        }

        if ($count < 1) {
            throw new OpenDiceException(
                'A dice formula must roll at least one die, but this one rolls none',
            );
        }

        if ($count > self::MAX_DICE) {
            throw new OpenDiceException(
                'A roll may use at most '.self::MAX_DICE." dice, but this one asks for {$count}",
            );
        }

        if (! self::isSafeInteger(self::largestTotal($terms))) {
            throw new OpenDiceException(
                'A roll may not reach a total above '.self::MAX_SAFE_INTEGER
                .', where whole numbers stop being exact',
            );
        }
    }

    /**
     * @return DiceTerm
     */
    private static function diceTerm(
        int $sign,
        string $countStr,
        string $sidesStr,
        ?string $suffix,
        ?string $multiplierStr,
    ): array {
        $sides = self::exactInteger($sidesStr, 'die side count');

        if ($sides < 1 || $sides > Rng::MAX_SIDES) {
            throw new OpenDiceException(
                'A die must have between 1 and '.Rng::MAX_SIDES." sides, but this one has {$sides}",
            );
        }

        $term = [
            'kind' => 'dice',
            'sign' => $sign,
            'count' => $countStr === '' ? 1 : self::exactInteger($countStr, 'die count'),
            'sides' => $sides,
        ];

        $bound = null;

        if ($suffix !== null) {
            if (preg_match(self::BOUND_SUFFIX, $suffix, $boundMatch) === 1) {
                $bound = $boundMatch;
            }
        }

        if ($suffix === 'adv' || $suffix === 'dis') {
            if ($term['count'] < 2) {
                throw new OpenDiceException("\"{$suffix}\" must choose between at least 2 dice");
            }

            $term['advantage'] = $suffix === 'adv' ? 'advantage' : 'disadvantage';
            $term['keep'] = [
                'mode' => $suffix === 'adv' ? 'kh' : 'kl',
                'n' => 1,
            ];
        } elseif ($suffix === '!' || $suffix === '!p') {
            $term['explode'] = true;

            if ($suffix === '!p') {
                $term['penetrate'] = true;
            }
        } elseif ($bound !== null) {
            $value = self::exactInteger($bound[3], 'bound');

            if ($value < 1) {
                throw new OpenDiceException(
                    "A bound must be at least 1, but \"{$suffix}\" bounds the dice at {$value}",
                );
            }

            $term['bound'] = [
                'mode' => $bound[2],
                'value' => $value,
                'scope' => $bound[1] !== '' ? 'total' : 'die',
            ];
        } elseif ($suffix !== null) {
            $written = substr($suffix, 2);
            $n = $written === '' ? 1 : self::exactInteger($written, 'keep count');

            if ($n < 1) {
                throw new OpenDiceException(
                    "A keep rule must keep at least one die, but \"{$suffix}\" keeps none",
                );
            }

            $term['keep'] = [
                'mode' => substr($suffix, 0, 2),
                'n' => $n,
            ];
        }

        if ($multiplierStr !== null) {
            $times = self::exactInteger(substr($multiplierStr, 1), 'multiplier');

            if ($times < 1) {
                throw new OpenDiceException(
                    "A multiplier must be at least 1, but \"{$multiplierStr}\" would erase the dice",
                );
            }

            $term['multiplier'] = $times;
        }

        return $term;
    }

    /**
     * @param  iterable<mixed>|null  $accepted
     * @return array<string, true>
     */
    private static function recognisedTags(?iterable $accepted): array {
        if ($accepted === null) {
            return [];
        }

        if (is_string($accepted)) {
            throw new OpenDiceException('Dice tags must be a list of words, not a single string');
        }

        $tags = [];
        $count = 0;

        foreach ($accepted as $tag) {
            if ($count >= self::MAX_TAGS) {
                throw new OpenDiceException(
                    'A roll may recognise at most '.self::MAX_TAGS.' tags',
                );
            }

            $count++;

            if (
                ! is_string($tag)
                || strlen($tag) > self::MAX_FORMULA_LENGTH
                || preg_match(self::TAG, $tag) !== 1
            ) {
                throw new OpenDiceException(
                    'A recognised tag must be a lowercase word of at most '
                    .self::MAX_FORMULA_LENGTH.' letters',
                );
            }

            $tags[$tag] = true;
        }

        return $tags;
    }

    /**
     * @param  list<Term>  $terms
     */
    private static function largestTotal(array $terms): int|float {
        $sum = 0;

        foreach ($terms as $t) {
            if (($t['kind'] ?? null) === 'flat') {
                $sum += abs((int) $t['value']);

                continue;
            }

            $most = (int) $t['count'] * (int) $t['sides'] * (! empty($t['explode']) ? self::MAX_EXPLOSIONS + 1 : 1);

            if (isset($t['bound']) && ($t['bound']['mode'] ?? null) === 'min') {
                $boundCeiling = ($t['bound']['scope'] ?? null) === 'die'
                    ? (int) $t['count'] * (int) $t['bound']['value']
                    : (int) $t['bound']['value'];
                $most = max($most, $boundCeiling);
            }

            $sum += $most * (int) ($t['multiplier'] ?? 1);
        }

        return $sum;
    }

    private static function exactInteger(string $digits, string $field): int {
        if ($digits === '' || preg_match('/^\d+$/', $digits) !== 1) {
            throw new OpenDiceException("A {$field} must be a whole number that stays exact");
        }

        if (strlen(ltrim($digits, '0') ?: '0') > 16) {
            throw new OpenDiceException("A {$field} must be a whole number that stays exact");
        }

        $value = (int) $digits;

        if (! self::isSafeInteger($value)) {
            throw new OpenDiceException("A {$field} must be a whole number that stays exact");
        }

        return $value;
    }

    private static function isSafeInteger(int|float $value): bool {
        if (! is_int($value)) {
            return false;
        }

        return $value <= self::MAX_SAFE_INTEGER && $value >= -self::MAX_SAFE_INTEGER;
    }

    private static function excerpt(string $text): string {
        $inert = preg_replace(self::FORMULA_CHARACTERS, '?', $text) ?? $text;

        return strlen($inert) > 40 ? substr($inert, 0, 40).'…' : $inert;
    }
}
