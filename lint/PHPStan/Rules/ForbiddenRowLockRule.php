<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Controllers must not take row locks. A locked read and the write it guards
 * belong together in a service.
 *
 * @implements Rule<MethodCall>
 */
final class ForbiddenRowLockRule implements Rule
{
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! str_contains(str_replace('\\', '/', $scope->getFile()), Structure::CONTROLLER_PATH)) {
            return [];
        }

        if (! $node->name instanceof Identifier || ! in_array($node->name->toString(), Structure::ROW_LOCK_METHODS, true)) {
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
