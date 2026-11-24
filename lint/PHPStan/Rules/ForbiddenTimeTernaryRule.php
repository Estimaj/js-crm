<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Ternary;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not branch on the hour in a ternary (see TimeOfDayBranch).
 *
 * @implements Rule<Ternary>
 */
final class ForbiddenTimeTernaryRule implements Rule
{
    public function getNodeType(): string
    {
        return Ternary::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return TimeOfDayBranch::check($scope, [$node->cond]);
    }
}
