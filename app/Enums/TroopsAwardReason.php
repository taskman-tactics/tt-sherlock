<?php

namespace App\Enums;

enum TroopsAwardReason: string {
    case TaskCompleted = 'task-completed';
    case Manual = 'manual';
}
