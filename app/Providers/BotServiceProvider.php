<?php

namespace App\Providers;

use App\Game\Events\AttackFailed;
use App\Game\Events\PointsAwarded;
use App\Game\Events\ReinforcementDispatched;
use App\Game\Events\ReinforcementReinforced;
use App\Game\Events\ReinforcementReturned;
use App\Game\Events\SubmissionApproved;
use App\Game\Events\SubmissionCreated;
use App\Game\Events\SubmissionRejected;
use App\Game\Events\SubmissionUpdated;
use App\Game\Events\TaskerSubmissionApproved;
use App\Game\Events\TaskerSubmissionCreated;
use App\Game\Events\TaskerSubmissionRejected;
use App\Game\Events\TerritoryCaptured;
use App\Game\Events\TroopsAwarded;
use App\Game\Events\TroopsDeserted;
use App\Game\Listeners\AnnounceOnAttackFailed;
use App\Game\Listeners\AnnounceOnPointsAwarded;
use App\Game\Listeners\AnnounceOnReinforcementArrived;
use App\Game\Listeners\AnnounceOnReinforcementDispatched;
use App\Game\Listeners\AnnounceOnTerritoryCaptured;
use App\Game\Listeners\AnnounceOnTroopsAwarded;
use App\Game\Listeners\AnnounceOnTroopsDeserted;
use App\Game\Listeners\CloseThreadOnSubmissionReviewed;
use App\Game\Listeners\CloseThreadOnTaskerSubmissionReviewed;
use App\Game\Listeners\CreateThreadOnSubmissionCreated;
use App\Game\Listeners\CreateThreadOnTaskerSubmissionCreated;
use App\Game\Listeners\PersistOnGameEvent;
use App\Game\Listeners\RejectPendingSubmissionsOnTerritoryCaptured;
use App\Game\Listeners\UpdateReviewMessageOnSubmissionUpdated;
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

        Event::listen('App\Game\Events\*', PersistOnGameEvent::class);
        Event::listen(SubmissionCreated::class, CreateThreadOnSubmissionCreated::class);
        Event::listen(SubmissionUpdated::class, UpdateReviewMessageOnSubmissionUpdated::class);
        Event::listen(AttackFailed::class, AnnounceOnAttackFailed::class);
        Event::listen(TerritoryCaptured::class, AnnounceOnTerritoryCaptured::class);
        Event::listen(TerritoryCaptured::class, RejectPendingSubmissionsOnTerritoryCaptured::class);
        Event::listen(PointsAwarded::class, AnnounceOnPointsAwarded::class);
        Event::listen(ReinforcementDispatched::class, AnnounceOnReinforcementDispatched::class);
        Event::listen(
            [ReinforcementReinforced::class, ReinforcementReturned::class],
            AnnounceOnReinforcementArrived::class,
        );
        Event::listen(
            [SubmissionApproved::class, SubmissionRejected::class],
            CloseThreadOnSubmissionReviewed::class,
        );
        Event::listen(TaskerSubmissionCreated::class, CreateThreadOnTaskerSubmissionCreated::class);
        Event::listen(TroopsAwarded::class, AnnounceOnTroopsAwarded::class);
        Event::listen(TroopsDeserted::class, AnnounceOnTroopsDeserted::class);
        Event::listen(
            [TaskerSubmissionApproved::class, TaskerSubmissionRejected::class],
            CloseThreadOnTaskerSubmissionReviewed::class,
        );
    }
}
