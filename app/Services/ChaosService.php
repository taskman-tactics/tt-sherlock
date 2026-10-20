<?php

namespace App\Services;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\PlayerRank;
use App\Enums\PlayerType;
use App\Laracord\Services\Service;
use App\Models\Admin;
use App\Models\Player;
use App\Models\Team;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Guild\Guild;
use Discord\Parts\Guild\Role;
use Discord\Parts\User\Member;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laracord\Laracord;

class ChaosService extends Service {
    protected int $interval = 50;

    protected bool $enabled = false;

    public function handle(): void {
        $napDuration = Collection::times(15, fn () => rand(1, 5))->sum();
        $this->console()->warn("Time for a {$napDuration}s nap...");
        sleep($napDuration);
        $this->console()->log('Oh boy... I feel refreshed!');
    }
}
