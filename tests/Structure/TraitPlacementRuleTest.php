<?php

namespace Tests\Structure;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\Structure\TraitPlacementRule;

/**
 * @extends RuleTestCase<TraitPlacementRule>
 */
class TraitPlacementRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new TraitPlacementRule;
    }

    public function test_a_trait_in_the_concerns_folder_produces_no_errors(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Concerns/CleanTrait.php'], []);
    }

    public function test_a_trait_outside_the_concerns_folder_names_the_folder_it_belongs_in(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Support/BreachingTrait.php'], [
            ['Trait App\Support\BreachingTrait must live in app/Concerns/.', 5],
        ]);
    }
}
