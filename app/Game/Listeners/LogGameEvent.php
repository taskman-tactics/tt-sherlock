<?php

namespace App\Game\Listeners;

use Laracord\HasLaracord;

class LogGameEvent {
    use HasLaracord;

    /**
     * @param  array<int, mixed>  $payload
     */
    public function handle(string $eventName, array $payload): void {
        $this->logger()->info($eventName, [
            'payload' => $payload[0] ?? null,
        ]);
    }
}
