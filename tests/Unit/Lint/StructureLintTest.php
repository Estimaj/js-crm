<?php

declare(strict_types=1);

namespace Tests\Unit\Lint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Runs the structure rules over tests/Fixtures/Structure. Each fixture is
 * either clean or breaks one rule, and the test checks that the rule reports
 * that breach and nothing else.
 */
final class StructureLintTest extends TestCase
{
    private const CLEAN = [
        'app/Services/Agenda/LintFixtureGoodBooking.php',
        'app/Services/Stock/LintFixtureGoodStock.php',
        'app/Services/Clients/LintFixtureRetentionPolicy.php',
        'app/Enums/LintFixtureGoodEnum.php',
        'app/Http/Controllers/LintFixtureGoodController.php',
        'app/Concerns/LintFixtureGoodTrait.php',
        'app/Contracts/LintFixtureGoodContract.php',
        'app/Http/Middleware/LintFixtureGoodMiddleware.php',
        'app/Http/Requests/LintFixtureGoodRequest.php',
        'app/Models/LintFixtureGoodModel.php',
        'app/Policies/LintFixtureGoodPolicy.php',
        'app/Providers/LintFixtureGoodProvider.php',
        'app/Rules/LintFixtureGoodRule.php',
    ];

    /** @var array<string, list<string>>|null */
    private static ?array $messages = null;

    /** @return iterable<string, array{string, string}> */
    public static function breaches(): iterable
    {
        yield 'a service named after another area' => ['app/Services/Agenda/Stock.php', 'App\Services\Agenda\Stock is named after the Stock area'];
        yield 'a service outside an area folder' => ['app/Services/LintFixtureRootService.php', 'must live in an area folder'];
        yield 'a service in an unknown area' => ['app/Services/Unknown/LintFixtureUnknownArea.php', 'Unknown service area Unknown'];
        yield 'a service importing HTTP' => ['app/Services/Stock/LintFixtureHttpImport.php', 'app/Services must not import Illuminate\Http\Request'];
        yield 'a service importing HTTP in a grouped import' => ['app/Services/Stock/LintFixtureGroupedImport.php', 'app/Services must not import Illuminate\Http\Request'];
        yield 'support importing a model' => ['app/Support/LintFixtureModelImport.php', 'app/Support must not import App\Models\Appointment'];
        yield 'an enum outside app/Enums' => ['app/Support/LintFixtureMisplacedEnum.php', 'Enum App\Support\LintFixtureMisplacedEnum must live in app/Enums'];
        yield 'an interface outside app/Contracts' => ['app/Models/LintFixtureMisplacedInterface.php', 'Interface App\Models\LintFixtureContract must live in app/Contracts'];
        yield 'a trait outside app/Concerns' => ['app/Support/LintFixtureMisplacedTrait.php', 'Trait App\Support\LintFixtureTrait must live in app/Concerns'];
        yield 'a model outside app/Models' => ['app/Support/LintFixtureMisplacedModel.php', 'Model App\Support\LintFixtureMisplacedModel must live in app/Models'];
        yield 'a policy outside app/Policies' => ['app/Support/LintFixtureMisplacedPolicy.php', 'Policy App\Support\LintFixtureMisplacedPolicy must live in app/Policies'];
        yield 'a request outside app/Http/Requests' => ['app/Support/LintFixtureMisplacedRequest.php', 'Request App\Support\LintFixtureMisplacedRequest must live in app/Http/Requests'];
        yield 'a middleware outside app/Http/Middleware' => ['app/Support/LintFixtureMisplacedMiddleware.php', 'Middleware App\Support\LintFixtureMisplacedMiddleware must live in app/Http/Middleware'];
        yield 'a provider outside app/Providers' => ['app/Support/LintFixtureMisplacedProvider.php', 'Provider App\Support\LintFixtureMisplacedProvider must live in app/Providers'];
        yield 'a rule outside app/Rules' => ['app/Support/LintFixtureMisplacedRule.php', 'Rule App\Support\LintFixtureMisplacedRule must live in app/Rules'];
        yield 'an enum importing a service' => ['app/Enums/LintFixtureEnumImport.php', 'app/Enums must not import App\Services\Stock\StockLedger'];
        yield 'a model importing a service' => ['app/Models/LintFixtureModelServiceImport.php', 'app/Models must not import App\Services\Stock\StockLedger'];
        yield 'a policy importing a request' => ['app/Policies/LintFixturePolicyHttpImport.php', 'app/Policies must not import App\Http\Requests\LintFixtureGoodRequest'];
        yield 'a rule importing a service' => ['app/Rules/LintFixtureRuleServiceImport.php', 'app/Rules must not import App\Services\Stock\StockLedger'];
        yield 'a trait importing a request' => ['app/Concerns/LintFixtureConcernHttpImport.php', 'app/Concerns must not import App\Http\Requests\LintFixtureGoodRequest'];
        yield 'a contract importing a service' => ['app/Contracts/LintFixtureContractServiceImport.php', 'app/Contracts must not import App\Services\Stock\StockLedger'];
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
        yield 'a controller calling the DB facade through a leading backslash' => ['app/Http/Controllers/LintFixtureBadLeadingBackslashDbController.php', 'Controllers must not call DB::transaction()'];
    }

    public function test_clean_fixtures_report_nothing(): void
    {
        foreach (self::CLEAN as $path) {
            $this->assertSame([], $this->messagesFor($path), $path);
        }
    }

    #[DataProvider('breaches')]
    public function test_rule_reports_its_breach(string $path, string $expected): void
    {
        $messages = $this->messagesFor($path);

        $this->assertCount(1, $messages, $path);
        $this->assertStringContainsString($expected, $messages[0]);
    }

    public function test_fixtures_report_only_the_expected_breaches(): void
    {
        $reported = array_sum(array_map('count', $this->report()));

        $this->assertSame(count(iterator_to_array(self::breaches())), $reported);
    }

    /** @return list<string> */
    private function messagesFor(string $path): array
    {
        return $this->report()[$path] ?? [];
    }

    /** @return array<string, list<string>> Structure messages keyed by fixture path. */
    private function report(): array
    {
        if (self::$messages !== null) {
            return self::$messages;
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
            $this->fail("PHPStan did not return a JSON report:\n".$process->getOutput().$process->getErrorOutput());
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
