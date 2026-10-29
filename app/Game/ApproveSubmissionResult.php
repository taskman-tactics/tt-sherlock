<?php

namespace App\Game;

use App\Game\Combat\AttackSimulation;
use App\Models\Submission;
use App\Models\Territory;

readonly class ApproveSubmissionResult {
    public function __construct(
        public Submission $submission,
        public Territory $territory,
        public bool $captured,
        public AttackSimulation $attack,
        public ?int $defenceReducedBy = null,
        public ?int $defenceAfter = null,
    ) {}
}
