<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not branch on the hour in a match, switch or ternary (see
 * TimeOfDayBranch). rules.neon gives the node type, so one class covers all
 * three. An if is checked by ForbiddenTimeIfRule, because it can have elseifs.
 *
 * @implements Rule<Node>
 */
final class ForbiddenTimeBranchRule implements Rule
{
    /** @param class-string<Node> $nodeType */
    public function __construct(private readonly string $nodeType) {}

    public function getNodeType(): string
    {
        return $this->nodeType;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return TimeOfDayBranch::check($scope, [$node->cond]);
    }
}
