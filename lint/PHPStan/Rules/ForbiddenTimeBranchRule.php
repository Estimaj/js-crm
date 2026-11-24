<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * A controller may not branch on the hour in a match, switch or ternary (see
 * TimeOfDayBranch). A match and a switch can test the hour in an arm or a case,
 * so those conditions count too. rules.neon gives the node type, so one class
 * covers all three. An if is checked by ForbiddenTimeIfRule, because it can
 * have elseifs.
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
        return TimeOfDayBranch::check($scope, self::conditions($node));
    }

    /** @return list<Node> */
    private static function conditions(Node $node): array
    {
        if ($node instanceof Match_) {
            $conditions = [$node->cond];

            foreach ($node->arms as $arm) {
                array_push($conditions, ...($arm->conds ?? []));
            }

            return $conditions;
        }

        if ($node instanceof Switch_) {
            $conditions = [$node->cond];

            foreach ($node->cases as $case) {
                if ($case->cond !== null) {
                    $conditions[] = $case->cond;
                }
            }

            return $conditions;
        }

        return $node instanceof Ternary ? [$node->cond] : [];
    }
}
