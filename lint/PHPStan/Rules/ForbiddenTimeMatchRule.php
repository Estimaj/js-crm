<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Match_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not match on the hour of the day (see TimeOfDayBranch).
 *
 * @implements Rule<Match_>
 */
final class ForbiddenTimeMatchRule implements Rule
{
    public function getNodeType(): string
    {
        return Match_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return TimeOfDayBranch::check($scope, [$node->cond]);
    }
}
