<?php

namespace App\Enums;

enum PointsAwardReason: string {
    case TerritoryCaptured = 'territory-captured';
    case TerritoryHeld = 'territory-held';
    case Manual = 'manual';
}
