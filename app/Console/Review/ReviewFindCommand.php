<?php

namespace App\Console\Review;

use App\Concerns\GuardsReviewCommands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Looks records up for the UI/UX reviewer. It only reads.
 */
class ReviewFindCommand extends Command
{
    use GuardsReviewCommands;

    protected $signature = 'review:find {model : A model in App\Models, for example Client} {conditions?* : field=value, or with != > < >= <=} {--limit=20 : Most records to print}';

    protected $description = 'Look up records by simple conditions, read-only (local and testing only)';

    public function handle(): int
    {
        if ($this->refusedOutsideLocalAndTesting()) {
            return self::FAILURE;
        }

        $class = $this->reviewModel((string) $this->argument('model'));
        if ($class === null) {
            return self::FAILURE;
        }

        $query = (new $class)->newQuery()->withoutGlobalScopes();

        foreach ((array) $this->argument('conditions') as $condition) {
            if (! preg_match('/^(\w+)(>=|<=|!=|=|>|<)(.*)$/s', (string) $condition, $m)) {
                $this->error("Condition '{$condition}' is not field=value (operators: = != > < >= <=).");

                return self::FAILURE;
            }
            if (! Schema::hasColumn((new $class)->getTable(), $m[1])) {
                $this->error('The '.(new $class)->getTable()." table has no column '{$m[1]}'.");

                return self::FAILURE;
            }
            $value = $this->reviewValue($m[3]);
            if ($value === null) {
                $m[2] === '!=' ? $query->whereNotNull($m[1]) : $query->whereNull($m[1]);
            } else {
                $column = $m[1];
                $m[2] === '!='
                    ? $query->where(fn ($q) => $q->where($column, '<>', $value)->orWhereNull($column))
                    : $query->where($column, $m[2], $value);
            }
        }

        try {
            $records = $query->orderBy((new $class)->getKeyName())->limit(max(1, (int) $this->option('limit')))->get();
        } catch (Throwable $e) {
            $this->error('The look-up failed: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($records as $record) {
            $this->line((string) json_encode($record->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $this->info($records->count().' found');

        return self::SUCCESS;
    }
}
