<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Controllers must not call the DB facade. Transactions and raw queries belong
 * in a service.
 *
 * @implements Rule<StaticCall>
 */
final class ForbiddenDbFacadeRule implements Rule
{
    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->class instanceof Name || ! in_array($scope->resolveName($node->class), [Structure::DB_FACADE, Structure::DB_FACADE_ALIAS], true)) {
            return [];
        }

        if (! Structure::inFolder($scope->getFile(), Structure::CONTROLLER_PATH)) {
            return [];
        }

        $method = $node->name instanceof Identifier ? $node->name->toString() : 'call';

        return [
            RuleErrorBuilder::message(sprintf(
                'Controllers must not call DB::%s(). Move the write into a service.',
                $method,
            ))->identifier('structure.controller')->build(),
        ];
    }
}
