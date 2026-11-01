<?php

namespace App\Discord\Reinforcements;

class DesertionMessage {
    public static function deserted(string $territoryName, int $newDefence): string {
        return "Troops in {$territoryName} grew restless with no fighting and deserted; defence fell to {$newDefence}.";
    }
}
