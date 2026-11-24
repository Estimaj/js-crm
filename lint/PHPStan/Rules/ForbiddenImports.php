<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/** The check the import rules share: does a file import a barred namespace? */
final class ForbiddenImports
{
    /**
     * @param  list<string>  $names  The fully qualified names the file imports.
     * @return list<IdentifierRuleError>
     */
    public static function check(Scope $scope, array $names): array
    {
        $layer = self::layerOf($scope->getFile());

        if ($layer === null) {
            return [];
        }

        $folder = Structure::FORBIDDEN_IMPORTS[$layer];
        $errors = [];

        foreach ($names as $name) {
            foreach ($folder['barred'] as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s must not import %s. %s',
                        rtrim($layer, '/'),
                        $name,
                        $folder['fix'],
                    ))->identifier('structure.imports')->build();

                    break;
                }
            }
        }

        return $errors;
    }

    private static function layerOf(string $file): ?string
    {
        $file = str_replace('\\', '/', $file);

        foreach (array_keys(Structure::FORBIDDEN_IMPORTS) as $layer) {
            if (str_contains($file, '/'.$layer)) {
                return $layer;
            }
        }

        return null;
    }
}
