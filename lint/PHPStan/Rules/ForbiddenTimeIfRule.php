<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\If_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not branch on the hour in an if or elseif (see TimeOfDayBranch).
 *
 * @implements Rule<If_>
 */
final class ForbiddenTimeIfRule implements Rule
{
    public function getNodeType(): string
    {
        return If_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $conditions = [$node->cond];

        foreach ($node->elseifs as $branch) {
            $conditions[] = $branch->cond;
        }

        return TimeOfDayBranch::check($scope, $conditions);
    }
}
