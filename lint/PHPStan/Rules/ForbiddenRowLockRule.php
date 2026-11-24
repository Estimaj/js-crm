<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Controllers must not take row locks. A locked read and the write it guards
 * belong together in a service. Eloquent forwards static calls such as
 * Model::lockForUpdate() to the query builder, so rules.neon registers this rule
 * for both MethodCall and StaticCall. PHPStan also gives a nullsafe call such as
 * $query?->lockForUpdate() a MethodCall node, so the MethodCall registration
 * covers it too.
 *
 * @implements Rule<Node>
 */
final class ForbiddenRowLockRule implements Rule
{
    /** @param class-string<Node> $nodeType */
    public function __construct(private readonly string $nodeType) {}

    public function getNodeType(): string
    {
        return $this->nodeType;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
            return [];
        }

        if (! $node->name instanceof Identifier || ! in_array($node->name->toString(), Structure::ROW_LOCK_METHODS, true)) {
            return [];
        }

        if (! Structure::inFolder($scope->getFile(), Structure::CONTROLLER_PATH)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Controllers must not take row locks (%s). Move the locked write into a service.',
                $node->name->toString(),
            ))->identifier('structure.controller')->build(),
        ];
    }
}
