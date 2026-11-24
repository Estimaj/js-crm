<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * An enum, interface or trait must live in the folder for its kind (see
 * Structure::FOLDERS). rules.neon gives the node type and the kind, so one
 * class covers all three.
 *
 * @implements Rule<Node>
 */
final class DeclarationPlacementRule extends AbstractPlacementRule implements Rule
{
    /** @param class-string<Node> $nodeType */
    public function __construct(private readonly string $nodeType, private readonly string $kind) {}

    public function getNodeType(): string
    {
        return $this->nodeType;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        return $this->misplaced($node->namespacedName->toString(), $this->kind);
    }
}
