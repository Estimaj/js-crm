<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/** Shared folder check for class-like declarations. */
abstract class AbstractPlacementRule
{
    /** @return list<IdentifierRuleError> */
    protected function misplaced(string $fqcn, string $kind): array
    {
        $folder = Structure::FOLDERS[$kind];

        if (str_starts_with($fqcn, $folder)) {
            return [];
        }

        return [$this->error(sprintf(
            '%s %s must live in %s.',
            ucfirst($kind),
            $fqcn,
            self::path($folder),
        ))];
    }

    protected function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('structure.placement')->build();
    }

    /** Turns App\Enums\ into app/Enums, so messages name the folder. */
    protected static function path(string $namespace): string
    {
        return 'app/'.str_replace('\\', '/', rtrim(substr($namespace, strlen('App\\')), '\\'));
    }
}
