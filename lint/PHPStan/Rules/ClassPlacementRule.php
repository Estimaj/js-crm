<?php

declare(strict_types=1);

namespace Lint\PHPStan\Rules;

use Lint\PHPStan\Structure;
use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Classes are placed by what they are: a model lives in app/Models, a request
 * in app/Http/Requests, and so on. Service classes also need an area folder.
 *
 * @implements Rule<Class_>
 */
final class ClassPlacementRule extends AbstractPlacementRule implements Rule
{
    private const SERVICES_NAMESPACE = 'App\\Services\\';

    public function getNodeType(): string
    {
        return Class_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->namespacedName === null) {
            return [];
        }

        $fqcn = $node->namespacedName->toString();
        $errors = [];

        $kind = $this->kindOf($node, $scope);

        if ($kind !== null) {
            $errors = $this->misplaced($fqcn, $kind);
        }

        if (str_starts_with($fqcn, self::SERVICES_NAMESPACE)) {
            $errors = [...$errors, ...$this->serviceArea($fqcn)];
        }

        return $errors;
    }

    /** The kind in Structure::FOLDERS this class is, or null when it has none. */
    private function kindOf(Class_ $node, Scope $scope): ?string
    {
        if ($node->extends !== null) {
            $parent = $scope->resolveName($node->extends);

            if (isset(Structure::PARENT_KINDS[$parent])) {
                return Structure::PARENT_KINDS[$parent];
            }

            if (str_ends_with($parent, 'Middleware')) {
                return 'middleware';
            }
        }

        foreach ($node->implements as $interface) {
            $name = $scope->resolveName($interface);

            if (isset(Structure::INTERFACE_KINDS[$name])) {
                return Structure::INTERFACE_KINDS[$name];
            }
        }

        if ($node->name instanceof Identifier && str_ends_with($node->name->toString(), 'Policy')) {
            return 'policy';
        }

        return null;
    }

    /** @return list<IdentifierRuleError> */
    private function serviceArea(string $fqcn): array
    {
        $segments = explode('\\', $fqcn);

        if (count($segments) !== 4) {
            return [$this->error(sprintf(
                'Service class %s must live in an area folder: app/Services/<Area>/<Class>.php.',
                $fqcn,
            ))];
        }

        [, , $area, $name] = $segments;

        if (! in_array($area, Structure::SERVICE_AREAS, true)) {
            return [$this->error(sprintf(
                'Unknown service area %s for %s. The areas are %s.',
                $area,
                $fqcn,
                implode(', ', Structure::SERVICE_AREAS),
            ))];
        }

        if (in_array($name, Structure::SERVICE_AREAS, true) && $name !== $area) {
            return [$this->error(sprintf(
                '%s is named after the %s area, so it must live in App\\Services\\%s.',
                $fqcn,
                $name,
                $name,
            ))];
        }

        return [];
    }

    private function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('structure.placement')->build();
    }
}
