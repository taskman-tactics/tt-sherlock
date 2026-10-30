<?php

namespace App\Enums;

enum ReinforcementStatus: string {
    case Dispatched = 'dispatched';
    case Reinforced = 'reinforced';
    case Returned = 'returned';
}
