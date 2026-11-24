<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Controllers must not branch on the hour of the day. The hour boundaries and
 * the greeting belong to App\Enums\TimeOfDay. The branch rules share this check.
 */
final class TimeOfDayBranch
{
    /**
     * @param  list<Node>  $conditions  The conditions of one branching statement.
     * @return list<IdentifierRuleError>
     */
    public static function check(Scope $scope, array $conditions): array
    {
        if (! Structure::inFolder($scope->getFile(), Structure::CONTROLLER_PATH)) {
            return [];
        }

        foreach ($conditions as $condition) {
            if (self::readsHour($condition)) {
                return [
                    RuleErrorBuilder::message('Controllers must not branch on the time of day. Use App\\Enums\\TimeOfDay.')
                        ->identifier('structure.controller')
                        ->build(),
                ];
            }
        }

        return [];
    }

    /** Whether the expression reads the hour of the day, such as $now->hour or $now?->hour. */
    private static function readsHour(Node $expr): bool
    {
        return (new NodeFinder)->findFirst(
            $expr,
            static fn (Node $child): bool => ($child instanceof PropertyFetch || $child instanceof NullsafePropertyFetch
                || $child instanceof MethodCall || $child instanceof NullsafeMethodCall)
                && $child->name instanceof Identifier
                && $child->name->toString() === 'hour',
        ) !== null;
    }
}
