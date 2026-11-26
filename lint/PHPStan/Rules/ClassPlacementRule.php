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

/**
 * Classes are placed by what they are: a model lives in app/Models, a request
 * in app/Http/Requests, and so on. Service classes also need an area folder.
 *
 * @implements Rule<Class_>
 */
final class ClassPlacementRule extends AbstractPlacementRule implements Rule
{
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
        $inServices = str_starts_with($fqcn, Structure::FOLDERS['service']);
        $kind = $this->kindOf($node, $scope, $inServices);

        $errors = $kind === null ? [] : $this->misplaced($fqcn, $kind);

        if ($inServices) {
            $errors = [...$errors, ...$this->serviceArea($fqcn), ...$this->serviceSuffix($fqcn)];
        }

        return $errors;
    }

    /**
     * The kind in Structure::FOLDERS this class is, or null when it has none.
     * Inside App\Services the name and suffix guesses below are skipped. Exact
     * parent and interface kinds still apply there.
     */
    private function kindOf(Class_ $node, Scope $scope, bool $inServices): ?string
    {
        if ($node->extends !== null) {
            $parent = $scope->resolveName($node->extends);

            if (isset(Structure::PARENT_KINDS[$parent])) {
                return Structure::PARENT_KINDS[$parent];
            }

            if (! $inServices && str_ends_with($parent, 'Middleware')) {
                return 'middleware';
            }
        }

        foreach ($node->implements as $interface) {
            $name = $scope->resolveName($interface);

            if (isset(Structure::INTERFACE_KINDS[$name])) {
                return Structure::INTERFACE_KINDS[$name];
            }
        }

        if (! $inServices && $node->name instanceof Identifier && str_ends_with($node->name->toString(), 'Policy')) {
            return 'policy';
        }

        return null;
    }

    /** @return list<IdentifierRuleError> */
    private function serviceSuffix(string $fqcn): array
    {
        if (str_ends_with($fqcn, Structure::SERVICE_SUFFIX)) {
            return [];
        }

        return [$this->error(sprintf(
            'Service class %s must end in %s.',
            $fqcn,
            Structure::SERVICE_SUFFIX,
        ))];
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
}
