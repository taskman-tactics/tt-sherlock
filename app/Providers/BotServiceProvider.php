<?php

namespace App\Providers;

use App\Game\Events\SubmissionCreated;
use App\Game\Listeners\CreatedThreadOnSubmissionCreated;
use App\Game\Listeners\LogGameEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Laracord\Commands\HelpCommand;
use Laracord\Laracord;
use Laracord\LaracordServiceProvider;

class BotServiceProvider extends LaracordServiceProvider {
    /**
     * Configure the bot instance.
     */
    public function bot(Laracord $bot): Laracord {
        return $bot
            ->plugins([
                //
            ])
            ->registerCommands([
                HelpCommand::class,
            ])
            ->withRoutes(function (Router $router) {
                //
            })
            ->withMiddleware(function (Middleware $middleware) {
                //
            });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void {
        parent::boot();

        Model::unguard();

        Event::listen('App\Game\Events\*', LogGameEvent::class);
        Event::listen(SubmissionCreated::class, CreatedThreadOnSubmissionCreated::class);
    }
}
