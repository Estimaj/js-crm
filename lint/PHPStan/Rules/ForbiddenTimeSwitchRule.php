<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not switch on the hour of the day (see TimeOfDayBranch).
 *
 * @implements Rule<Switch_>
 */
final class ForbiddenTimeSwitchRule implements Rule
{
    public function getNodeType(): string
    {
        return Switch_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return TimeOfDayBranch::check($scope, [$node->cond]);
    }
}
