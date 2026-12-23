<?php

namespace App\Providers;

use App\Console\Review\ReviewCreateCommand;
use App\Console\Review\ReviewFindCommand;
use App\Console\Review\ReviewResetCommand;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Sentry\State\Scope;

use function Sentry\configureScope;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sentry events carry the signed-in Staff member's id, and nothing else about them.
        Event::listen(function (Authenticated $event): void {
            configureScope(function (Scope $scope) use ($event): void {
                $scope->setUser(['id' => $event->user->getAuthIdentifier()]);
            });
        });
        Event::listen(function (Logout $event): void {
            configureScope(function (Scope $scope): void {
                $scope->removeUser();
            });
        });

        // The review commands exist only where the reviewer's own stack runs.
        if ($this->app->environment(['local', 'testing'])) {
            $this->commands([ReviewCreateCommand::class, ReviewFindCommand::class, ReviewResetCommand::class]);
        }
    }
}
