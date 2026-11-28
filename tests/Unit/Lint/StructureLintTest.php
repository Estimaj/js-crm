<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the structure rules over tests/Fixtures/Structure. Each breach row names
 * a fixture and the message it must produce. A fixture with no breach row must
 * report nothing, which the count test checks.
 */
final class StructureLintTest extends TestCase
{
    /** @var array<string, list<string>>|null */
    private static ?array $messages = null;

    /** The PHPStan failure, so later tests fail with it instead of running PHPStan again. */
    private static ?string $failure = null;

    /** @return iterable<string, array{string, string}> */
    public static function breaches(): iterable
    {
        yield 'a service named after another area' => ['app/Services/Appointments/Stock.php', 'App\Services\Appointments\Stock is named after the Stock area'];
        yield 'a service named after another area also lacking the suffix' => ['app/Services/Appointments/Stock.php', 'App\Services\Appointments\Stock must end in Service'];
        yield 'a service without the suffix' => ['app/Services/Stock/LintFixtureBareLedger.php', 'App\Services\Stock\LintFixtureBareLedger must end in Service'];
        yield 'a service ending in lowercase service' => ['app/Services/Stock/LintFixtureLowercaseservice.php', 'App\Services\Stock\LintFixtureLowercaseservice must end in Service'];
        yield 'a service ending in Services' => ['app/Services/Stock/LintFixturePluralServices.php', 'App\Services\Stock\LintFixturePluralServices must end in Service'];
        yield 'a service outside an area folder' => ['app/Services/LintFixtureRootService.php', 'must live in an area folder'];
        yield 'a service in an unknown area' => ['app/Services/Unknown/LintFixtureUnknownArea.php', 'Unknown service area Unknown'];
        yield 'a service importing HTTP' => ['app/Services/Stock/LintFixtureHttpImport.php', 'app/Services must not import Illuminate\Http\Request'];
        yield 'a service importing HTTP in a grouped import' => ['app/Services/Stock/LintFixtureGroupedImport.php', 'app/Services must not import Illuminate\Http\Request'];
        yield 'support importing a model' => ['app/Support/LintFixtureModelImport.php', 'app/Support must not import App\Models\Appointment'];
        yield 'an enum outside app/Enums' => ['app/Support/LintFixtureMisplaced.php', 'Enum App\Support\LintFixtureMisplacedEnum must live in app/Enums'];
        yield 'an interface outside app/Contracts' => ['app/Models/LintFixtureMisplacedInterface.php', 'Interface App\Models\LintFixtureMisplacedInterface must live in app/Contracts'];
        yield 'a trait outside app/Concerns' => ['app/Support/LintFixtureMisplaced.php', 'Trait App\Support\LintFixtureMisplacedTrait must live in app/Concerns'];
        yield 'a model outside app/Models' => ['app/Support/LintFixtureMisplaced.php', 'Model App\Support\LintFixtureMisplacedModel must live in app/Models'];
        yield 'a policy outside app/Policies' => ['app/Support/LintFixtureMisplaced.php', 'Policy App\Support\LintFixtureMisplacedPolicy must live in app/Policies'];
        yield 'a request outside app/Http/Requests' => ['app/Support/LintFixtureMisplaced.php', 'Request App\Support\LintFixtureMisplacedRequest must live in app/Http/Requests'];
        yield 'a middleware outside app/Http/Middleware' => ['app/Support/LintFixtureMisplaced.php', 'Middleware App\Support\LintFixtureMisplacedMiddleware must live in app/Http/Middleware'];
        yield 'a provider outside app/Providers' => ['app/Support/LintFixtureMisplaced.php', 'Provider App\Support\LintFixtureMisplacedProvider must live in app/Providers'];
        yield 'a rule outside app/Rules' => ['app/Support/LintFixtureMisplaced.php', 'Rule App\Support\LintFixtureMisplacedRule must live in app/Rules'];
        yield 'an enum importing a service' => ['app/Enums/LintFixtureEnumImport.php', 'app/Enums must not import App\Services\Stock\StockLedgerService'];
        yield 'a model importing a service' => ['app/Models/LintFixtureModelServiceImport.php', 'app/Models must not import App\Services\Stock\StockLedgerService'];
        yield 'a policy importing a request' => ['app/Policies/LintFixturePolicyHttpImport.php', 'app/Policies must not import App\Http\Requests\LintFixtureGoodRequest'];
        yield 'a rule importing a service' => ['app/Rules/LintFixtureRuleServiceImport.php', 'app/Rules must not import App\Services\Stock\StockLedgerService'];
        yield 'a trait importing a request' => ['app/Concerns/LintFixtureConcernHttpImport.php', 'app/Concerns must not import App\Http\Requests\LintFixtureGoodRequest'];
        yield 'a contract importing a service' => ['app/Contracts/LintFixtureContractServiceImport.php', 'app/Contracts must not import App\Services\Stock\StockLedgerService'];
        yield 'a controller using the DB facade' => ['app/Http/Controllers/LintFixtureBadController.php', 'Controllers must not call DB::transaction()'];
        yield 'a controller taking a row lock' => ['app/Http/Controllers/LintFixtureBadLockController.php', 'Controllers must not take row locks (lockForUpdate)'];
        yield 'a controller branching on the hour with match' => ['app/Http/Controllers/LintFixtureBadMatchController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on the hour with if' => ['app/Http/Controllers/LintFixtureBadIfController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on the hour with a ternary' => ['app/Http/Controllers/LintFixtureBadTernaryController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on the hour with switch' => ['app/Http/Controllers/LintFixtureBadSwitchController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on the hour with match on true' => ['app/Http/Controllers/LintFixtureBadMatchTrueController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on the hour with switch on true' => ['app/Http/Controllers/LintFixtureBadSwitchTrueController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller branching on a nullsafe hour' => ['app/Http/Controllers/LintFixtureBadNullsafeController.php', 'Controllers must not branch on the time of day'];
        yield 'a controller taking a row lock through a static call' => ['app/Http/Controllers/LintFixtureBadStaticLockController.php', 'Controllers must not take row locks (lockForUpdate)'];
        yield 'a controller taking a row lock through a nullsafe call' => ['app/Http/Controllers/LintFixtureBadNullsafeLockController.php', 'Controllers must not take row locks (lockForUpdate)'];
        yield 'a controller calling the DB facade through a leading backslash' => ['app/Http/Controllers/LintFixtureBadLeadingBackslashDbController.php', 'Controllers must not call DB::transaction()'];
    }

    #[DataProvider('breaches')]
    public function test_rule_reports_its_breach(string $path, string $expected): void
    {
        $matches = array_filter(
            $this->report()[$path] ?? [],
            static fn (string $message): bool => str_contains($message, $expected),
        );

        $this->assertCount(1, $matches, "Expected one \"{$expected}\" in {$path}.");
    }

    public function test_fixtures_report_only_the_expected_breaches(): void
    {
        $report = $this->report();
        $reported = array_sum(array_map('count', $report));

        $this->assertSame(
            count(iterator_to_array(self::breaches())),
            $reported,
            json_encode($report, JSON_PRETTY_PRINT),
        );
    }

    /** @return array<string, list<string>> Structure messages keyed by fixture path. */
    private function report(): array
    {
        if (self::$messages !== null) {
            return self::$messages;
        }

        if (self::$failure !== null) {
            $this->fail(self::$failure);
        }

        $root = dirname(__DIR__, 3);
        $fixtures = realpath(__DIR__.'/../../Fixtures/Structure');

        $process = new Process([
            PHP_BINARY,
            $root.'/vendor/bin/phpstan',
            'analyse',
            '--configuration='.$fixtures.'/phpstan.neon',
            '--error-format=json',
            '--no-progress',
            '--memory-limit=1G',
        ], $root);
        $process->run();

        $report = json_decode($process->getOutput(), true);

        if (! is_array($report)) {
            self::$failure = "PHPStan did not return a JSON report:\n".$process->getOutput().$process->getErrorOutput();
            $this->fail(self::$failure);
        }

        $messages = [];

        foreach ($report['files'] ?? [] as $file => $result) {
            $relative = substr((string) $file, strlen($fixtures) + 1);

            foreach ($result['messages'] as $message) {
                if (str_starts_with($message['identifier'] ?? '', 'structure.')) {
                    $messages[$relative][] = $message['message'];
                }
            }
        }

        return self::$messages = $messages;
    }
}
