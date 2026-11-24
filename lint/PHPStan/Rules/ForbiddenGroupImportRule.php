<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * The grouped form of an import, such as `use Illuminate\Http\{Request}`. It is
 * a separate node from a plain `use`, so ForbiddenImportRule never sees it.
 *
 * @implements Rule<GroupUse>
 */
final class ForbiddenGroupImportRule implements Rule
{
    public function getNodeType(): string
    {
        return GroupUse::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        // A group without a keyword has type UNKNOWN, and its items carry the
        // real type. An item without its own keyword takes the group's type.
        $groupType = $node->type === Use_::TYPE_UNKNOWN ? Use_::TYPE_NORMAL : $node->type;
        $prefix = $node->prefix->toString();
        $names = [];

        foreach ($node->uses as $use) {
            $type = $use->type === Use_::TYPE_UNKNOWN ? $groupType : $use->type;

            if ($type === Use_::TYPE_NORMAL) {
                $names[] = $prefix.'\\'.$use->name->toString();
            }
        }

        return ForbiddenImports::check($scope, $names);
    }
}
