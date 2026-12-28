<?php

namespace App\Providers;

use App\Console\Review\ReviewCreateCommand;
use App\Console\Review\ReviewFindCommand;
use App\Console\Review\ReviewResetCommand;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->limitPasswordResets();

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

    /**
     * Both password reset forms are open to anyone, so each allows 6 posts a minute from one IP.
     */
    private function limitPasswordResets(): void
    {
        foreach (['forgot-password', 'reset-password'] as $name) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute(6)
                ->by((string) $request->ip())
                ->response(fn () => back()->withErrors(['email' => __('auth.too_many_requests')])));
        }
    }
}
