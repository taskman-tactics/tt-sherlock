<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownUser;
use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;
use stdClass;
use Throwable;

class RawWatch extends Event {
    protected $handler = 'raw';

    public function register(): self {
        $this->discord()->on($this->getHandler(), [$this, 'handle']);

        return $this;
    }

    public function handle(stdClass $raw, Discord $discord): void {
        $this->console->log(json_encode($raw));
    }
}
