<?php

namespace Tools\Structure;

use PhpParser\Node;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Checks that every trait lives in app/Concerns.
 *
 * PHPStan does not report a trait declaration as an InClassNode, so this rule
 * reads the declaration itself.
 *
 * @implements Rule<Trait_>
 */
final class TraitPlacementRule implements Rule
{
    public function getNodeType(): string
    {
        return Trait_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (FolderTable::isInFolder($scope->getFile(), 'concern')) {
            return [];
        }

        $folder = FolderTable::folderFor('concern');
        $name = $node->namespacedName?->toString() ?? $node->name?->toString();

        return [
            RuleErrorBuilder::message("Trait {$name} must live in {$folder}/.")
                ->identifier('structure.concernFolder')
                ->build(),
        ];
    }
}
