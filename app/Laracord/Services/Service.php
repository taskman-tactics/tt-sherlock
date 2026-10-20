<?php

namespace App\Laracord\Services;

use Laracord\Services\Exceptions\InvalidServiceInterval;
use Laracord\Services\Service as LaracordService;
use React\EventLoop\TimerInterface;

abstract class Service extends LaracordService
{
    protected TimerInterface $timer;

    /**
     * @throws InvalidServiceInterval
     */
    public function boot(): self {
        if ($this->getInterval() < 1) {
            throw new InvalidServiceInterval($this->getName());
        }

        $this->timer = $this->bot->getLoop()->addPeriodicTimer(
            $this->getInterval(),
            fn () => $this->handle()
        );

        return $this;
    }

    protected function unregister(): void {
        $this->bot->getLoop()->cancelTimer($this->timer);
    }
}
