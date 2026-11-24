<?php

namespace Tools\Structure;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class EnumFolderRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->getClassReflection()->isEnum()) {
            return [];
        }

        if (FolderTable::isInFolder($scope->getFile(), FolderTable::ENUM)) {
            return [];
        }

        $folder = FolderTable::folderFor(FolderTable::ENUM);

        return [
            RuleErrorBuilder::message("Enum {$node->getClassReflection()->getName()} must live in {$folder}/.")
                ->identifier('structure.enumFolder')
                ->build(),
        ];
    }
}
