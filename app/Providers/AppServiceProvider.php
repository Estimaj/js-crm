<?php

namespace App\Providers;

use App\Console\Review\ReviewCreateCommand;
use App\Console\Review\ReviewFindCommand;
use App\Console\Review\ReviewResetCommand;
use Illuminate\Support\ServiceProvider;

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
        // The review commands exist only where the reviewer's own stack runs.
        if ($this->app->environment(['local', 'testing'])) {
            $this->commands([ReviewCreateCommand::class, ReviewFindCommand::class, ReviewResetCommand::class]);
        }
    }
}
