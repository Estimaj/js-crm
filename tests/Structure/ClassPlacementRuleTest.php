<?php

namespace Tests\Structure;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tools\Structure\ClassPlacementRule;

/**
 * @extends RuleTestCase<ClassPlacementRule>
 */
class ClassPlacementRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ClassPlacementRule;
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function kinds(): array
    {
        return [
            'controller' => ['Controller', 'Http/Controllers', 'Controller', 'app/Http/Controllers'],
            'form request' => ['Request', 'Http/Requests', 'Form request', 'app/Http/Requests'],
            'middleware' => ['Middleware', 'Http/Middleware', 'Middleware', 'app/Http/Middleware'],
            'provider' => ['Provider', 'Providers', 'Service provider', 'app/Providers'],
            'model' => ['Model', 'Models', 'Model', 'app/Models'],
            'policy' => ['Policy', 'Policies', 'Policy', 'app/Policies'],
            'validation rule' => ['Rule', 'Rules', 'Validation rule', 'app/Rules'],
            'interface' => ['Interface', 'Contracts', 'Interface', 'app/Contracts'],
        ];
    }

    #[DataProvider('kinds')]
    public function test_a_correctly_placed_class_produces_no_errors(string $kind, string $folder): void
    {
        $this->analyse([__DIR__."/Fixtures/app/{$folder}/Clean{$kind}.php"], []);
    }

    #[DataProvider('kinds')]
    public function test_a_misplaced_class_names_the_folder_it_belongs_in(string $kind, string $folder, string $label, string $expected): void
    {
        // Fixtures that extend or implement something import it, which pushes the class to line 7.
        $line = in_array($kind, ['Policy', 'Interface'], true) ? 5 : 7;

        $this->analyse([__DIR__."/Fixtures/app/Support/Breaching{$kind}.php"], [
            ["{$label} App\\Support\\Breaching{$kind} must live in {$expected}/.", $line],
        ]);
    }

    public function test_a_class_named_as_a_policy_is_checked_as_a_policy_whatever_it_extends(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Policies/PolicyExtendingModel.php'], []);
        $this->analyse([__DIR__.'/Fixtures/app/Support/PolicyNamedPolicy.php'], [
            ['Policy App\Support\PolicyExtendingModelPolicy must live in app/Policies/.', 7],
        ]);
    }

    public function test_a_class_extending_middleware_is_checked_as_middleware(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Http/Middleware/CleanMiddleware.php'], []);
    }
}
