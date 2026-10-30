<?php

namespace App\Tasks;

use App\Game\GameCoordinator;
use Laracord\Tasks\Task;

class CheckDispatchedReinforcementsTask extends Task {
    protected int $interval = 60;

    public function handle(): void {
        app(GameCoordinator::class)->checkForDispatchedReinforcements();
    }
}
