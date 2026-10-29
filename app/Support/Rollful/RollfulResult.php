<?php

namespace App\Support\Rollful;

readonly class RollfulResult {
    /**
     * @param  list<array{sides: int, sign: int, kept: list<int|float>, multiplier: int|float, results?: list<int|float>, keptFlags?: list<bool>, advantageState?: string, total?: int|float, ...}>  $dice
     * @param  list<int|float>  $modifiers
     */
    public function __construct(
        public string $formula,
        public array $dice,
        public int $modifier,
        public array $modifiers,
        public int $total,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self {
        $dice = $data['dice'] ?? [];
        $modifiers = $data['modifiers'] ?? [];

        if (! is_array($dice)) {
            $dice = [];
        }

        if (! is_array($modifiers)) {
            $modifiers = [];
        }

        return new self(
            formula: (string) ($data['formula'] ?? ''),
            dice: array_values($dice),
            modifier: (int) ($data['modifier'] ?? 0),
            modifiers: array_values($modifiers),
            total: (int) ($data['total'] ?? 0),
        );
    }
}
