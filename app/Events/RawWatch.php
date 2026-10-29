<?php

namespace App\Events;

use Discord\Discord;
use Laracord\Events\Event;
use stdClass;

class RawWatch extends Event {
    protected $handler = 'raw';

    protected $enabled = false;

    public function register(): self {
        $this->discord()->on($this->getHandler(), [$this, 'handle']);

        return $this;
    }

    public function handle(stdClass $raw, Discord $discord): void {
        $this->logger()->debug(json_encode($raw));
    }
}
