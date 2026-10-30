<?php

namespace App\Enums;

enum TaskTier: string {
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';
    case Elite = 'elite';
    case Passive = 'passive';
    case Extra = 'extra';
    case Pets = 'pets';

    public function getTroops(bool $isPassive): int {
        return match ($this) {
            self::Easy => $isPassive ? 1 : 4,
            self::Medium => $isPassive ? 2 : 6,
            self::Hard => $isPassive ? 4 : 12,
            self::Elite => $isPassive ? 5 : 16,
            self::Passive, self::Extra, self::Pets => 3,
        };
    }

    public function isCombatTier(): bool {
        return match ($this) {
            self::Easy, self::Medium, self::Hard, self::Elite => true,
            default => false,
        };
    }
}
