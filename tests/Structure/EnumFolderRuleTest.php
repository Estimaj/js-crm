<?php

namespace Tests\Structure;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\Structure\EnumFolderRule;

/**
 * @extends RuleTestCase<EnumFolderRule>
 */
class EnumFolderRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new EnumFolderRule;
    }

    public function test_an_enum_in_the_enums_folder_produces_no_errors(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Enums/CleanEnum.php'], []);
    }

    public function test_an_enum_outside_the_enums_folder_names_the_folder_it_belongs_in(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Http/BreachingEnum.php'], [
            ['Enum App\Http\BreachingEnum must live in app/Enums/.', 5],
        ]);
    }
}
