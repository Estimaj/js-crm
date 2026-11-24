<?php

namespace Tools\Structure;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps services in their area folders.
 *
 * A service is any class under app/Services. It must sit in
 * app/Services/<Area>/ for one of FolderTable::SERVICE_AREAS, and a class
 * named after an area (a CamelCase word of its name) must sit in that area.
 *
 * @implements Rule<InClassNode>
 */
final class ServiceAreaRule implements Rule
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $reflection = $node->getClassReflection();

        if ($reflection->isEnum() || $reflection->isInterface()) {
            return [];
        }

        $relative = FolderTable::relativePath($scope->getFile());
        $root = FolderTable::folderFor('service').'/';

        if ($relative === null || ! str_starts_with($relative, $root)) {
            return [];
        }

        $segments = explode('/', substr($relative, strlen($root)));
        $area = count($segments) > 1 ? $segments[0] : null;
        $allowed = implode(', ', FolderTable::SERVICE_AREAS);
        $name = $reflection->getName();

        if ($area === null) {
            return [
                RuleErrorBuilder::message("Service {$name} must live in an area folder under {$root}. Allowed areas: {$allowed}.")
                    ->identifier('structure.serviceOutsideArea')
                    ->build(),
            ];
        }

        if (! in_array($area, FolderTable::SERVICE_AREAS, true)) {
            return [
                RuleErrorBuilder::message("Service {$name} is in {$root}{$area}/, which is not an allowed area. Allowed areas: {$allowed}.")
                    ->identifier('structure.serviceUnknownArea')
                    ->build(),
            ];
        }

        $short = $reflection->getNativeReflection()->getShortName();

        foreach (FolderTable::SERVICE_AREAS as $named) {
            if ($named !== $area && $this->hasWord($short, $named)) {
                return [
                    RuleErrorBuilder::message("Service {$name} is named after {$named} and must live in {$root}{$named}/.")
                        ->identifier('structure.serviceWrongArea')
                        ->build(),
                ];
            }
        }

        return [];
    }

    /**
     * Whether $word appears in the CamelCase $name as a whole word, so
     * "PaymentsDesk" has "Payments" but "Paymentsy" does not.
     */
    private function hasWord(string $name, string $word): bool
    {
        return preg_match('/(?<![a-z])'.preg_quote($word, '/').'(?![a-z])/', $name) === 1;
    }
}
