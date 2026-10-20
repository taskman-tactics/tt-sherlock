<?php

namespace App\Laracord;

trait HasConsole {
    private function console() {
        return app('bot')->console();
    }
}
