<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Use_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A folder may not import a namespace from a layer above it (see
 * Structure::FORBIDDEN_IMPORTS). This rule checks plain `use` statements, and
 * ForbiddenGroupImportRule checks the grouped form. Only class imports count.
 *
 * @implements Rule<Use_>
 */
final class ForbiddenImportRule implements Rule
{
    public function getNodeType(): string
    {
        return Use_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->type !== Use_::TYPE_NORMAL) {
            return [];
        }

        $names = [];

        foreach ($node->uses as $use) {
            $names[] = $use->name->toString();
        }

        return ForbiddenImports::check($scope, $names);
    }
}
