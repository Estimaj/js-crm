<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/** @implements Rule<Trait_> */
final class TraitPlacementRule extends AbstractPlacementRule implements Rule
{
    public function getNodeType(): string
    {
        return Trait_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        return $this->misplaced($node->namespacedName->toString(), 'trait');
    }
}
