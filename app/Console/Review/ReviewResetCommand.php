<?php

namespace App\Console\Review;

use App\Concerns\GuardsReviewCommands;
use Illuminate\Console\Command;

/**
 * Puts the database back to the empty state (the testing login only) or to the
 * demo state, as the browser check does between its two passes.
 */
class ReviewResetCommand extends Command
{
    use GuardsReviewCommands;

    protected $signature = 'review:reset {state : empty or demo}';

    protected $description = 'Reset the database to the empty or the demo state (local and testing only)';

    public function handle(): int
    {
        if ($this->refusedOutsideLocalAndTesting()) {
            return self::FAILURE;
        }

        $state = (string) $this->argument('state');
        if (! in_array($state, ['empty', 'demo'], true)) {
            $this->error("Unknown state '{$state}'. Use empty or demo. Nothing was changed.");

            return self::FAILURE;
        }

        $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);
        if ($state === 'demo') {
            $this->call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
        }

        $this->info("The database is in the {$state} state.");

        return self::SUCCESS;
    }
}
