<?php

namespace Tests\Structure;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tools\Structure\ServiceAreaRule;

/**
 * @extends RuleTestCase<ServiceAreaRule>
 */
class ServiceAreaRuleTest extends RuleTestCase
{
    private const ALLOWED = 'Allowed areas: Agenda, Clients, Dashboard, Payments, Services, Stock.';

    protected function getRule(): Rule
    {
        return new ServiceAreaRule;
    }

    public function test_services_in_the_allowed_areas_produce_no_errors(): void
    {
        $this->analyse([
            __DIR__.'/Fixtures/app/Services/Agenda/Booking.php',
            __DIR__.'/Fixtures/app/Services/Payments/Payments.php',
        ], []);
    }

    public function test_a_service_outside_an_area_folder_fails(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Services/Loose.php'], [
            ['Service App\Services\Loose must live in an area folder under app/Services/. '.self::ALLOWED, 5],
        ]);
    }

    public function test_a_service_in_an_unlisted_area_fails_and_lists_the_allowed_areas(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Services/Billing/Invoicer.php'], [
            ['Service App\Services\Billing\Invoicer is in app/Services/Billing/, which is not an allowed area. '.self::ALLOWED, 5],
        ]);
    }

    public function test_a_class_named_after_an_area_but_in_another_area_names_the_right_one(): void
    {
        $this->analyse([__DIR__.'/Fixtures/app/Services/Agenda/PaymentsDesk.php'], [
            ['Service App\Services\Agenda\PaymentsDesk is named after Payments and must live in app/Services/Payments/.', 5],
        ]);
    }
}
