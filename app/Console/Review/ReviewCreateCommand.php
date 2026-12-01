<?php

namespace App\Console\Review;

use App\Concerns\GuardsReviewCommands;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Lets the UI/UX reviewer set up the data a changed screen needs: one record of
 * a model, made by its factory from the given attributes.
 */
class ReviewCreateCommand extends Command
{
    use GuardsReviewCommands;

    protected $signature = 'review:create {model : A model in App\Models, for example Client} {attributes?* : key=value pairs the factory uses}';

    protected $description = 'Create a record from its factory (local and testing only)';

    public function handle(): int
    {
        if ($this->refusedOutsideLocalAndTesting()) {
            return self::FAILURE;
        }

        $class = $this->reviewModel((string) $this->argument('model'));
        if ($class === null) {
            return self::FAILURE;
        }

        if (! in_array(HasFactory::class, class_uses_recursive($class), true)) {
            $this->error("{$class} has no factory. Nothing was written.");

            return self::FAILURE;
        }

        $attributes = [];
        foreach ((array) $this->argument('attributes') as $pair) {
            if (! str_contains((string) $pair, '=')) {
                $this->error("Attribute '{$pair}' is not key=value. Nothing was written.");

                return self::FAILURE;
            }
            [$key, $raw] = explode('=', (string) $pair, 2);
            $attributes[$key] = $this->reviewValue($raw);
        }

        $table = (new $class)->getTable();
        foreach (array_keys($attributes) as $key) {
            if (! Schema::hasColumn($table, (string) $key)) {
                $this->error("The {$table} table has no column '{$key}'. Nothing was written.");

                return self::FAILURE;
            }
        }

        try {
            $record = DB::transaction(fn () => Factory::factoryForModel($class)->create($attributes));
        } catch (Throwable $e) {
            $this->error('The factory rejected these attributes: '.$e->getMessage().' Nothing was written.');

            return self::FAILURE;
        }

        $this->info('Created '.class_basename($class).' #'.$record->getKey());
        $this->line((string) json_encode($record->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
