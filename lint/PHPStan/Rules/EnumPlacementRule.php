<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Enum_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/** @implements Rule<Enum_> */
final class EnumPlacementRule extends AbstractPlacementRule implements Rule
{
    public function getNodeType(): string
    {
        return Enum_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        return $this->misplaced($node->namespacedName->toString(), 'enum');
    }
}
