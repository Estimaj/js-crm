<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

/**
 * What every `review:` console command shares: it runs only in local and
 * testing, and it only touches models in App\Models.
 */
trait GuardsReviewCommands
{
    /** Prints a refusal and returns true when the app environment is not local or testing. */
    protected function refusedOutsideLocalAndTesting(): bool
    {
        if (app()->environment(['local', 'testing'])) {
            return false;
        }

        $this->error('Refused: the review commands run only when APP_ENV is local or testing, and this app is in '.app()->environment().'. Nothing was written.');

        return true;
    }

    /**
     * The class of a model given by short name (Client), or null with the reason printed.
     *
     * @return class-string<Model>|null
     */
    protected function reviewModel(string $name): ?string
    {
        $class = 'App\\Models\\'.$name;

        if (! preg_match('/^\w+$/', $name) || ! is_subclass_of($class, Model::class) || ! (new ReflectionClass($class))->isInstantiable()) {
            $this->error("Unknown model '{$name}'. Use the class name of a model in App\\Models, for example Client.");

            return null;
        }

        return $class;
    }

    /** The value of a key=value pair: a number, true, false or null is read as such, anything else stays text. */
    protected function reviewValue(string $raw): mixed
    {
        return match (true) {
            $raw === 'null' => null,
            $raw === 'true' => true,
            $raw === 'false' => false,
            (bool) preg_match('/^-?(0|[1-9]\d{0,14})$/', $raw) => (int) $raw,
            default => $raw,
        };
    }
}
