<?php

namespace Tests\Unit\Browser;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Browser\PagePlan;

class PagePlanTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/page-plan-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);

        parent::tearDown();
    }

    public function test_it_reads_the_pages_of_a_plan(): void
    {
        file_put_contents($this->dir.'/plan.json', json_encode(['pages' => [
            ['page' => 'clients/history', 'path' => '/clients/1'],
            ['page' => 'dashboard', 'path' => '/dashboard'],
        ]]));

        $plan = PagePlan::fromFile($this->dir.'/plan.json');

        $this->assertSame([
            ['page' => 'clients/history', 'path' => '/clients/1', 'steps' => [], 'states' => ['empty', 'demo']],
            ['page' => 'dashboard', 'path' => '/dashboard', 'steps' => [], 'states' => ['empty', 'demo']],
        ], $plan->pages());
    }

    public function test_it_reads_the_steps_that_open_a_dialog(): void
    {
        file_put_contents($this->dir.'/plan.json', json_encode(['pages' => [
            ['page' => 'obligations/offer', 'path' => '/obligations', 'states' => ['demo'], 'steps' => [
                ['press' => 'Adicionar obrigação'],
                ['type' => 'amount', 'value' => '120,00'],
                ['select' => 'type', 'value' => 'iva'],
                ['click' => '#save'],
                ['waitForText' => 'Criar despesa associada?'],
            ]],
        ]]));

        $this->assertSame([[
            'page' => 'obligations/offer',
            'path' => '/obligations',
            'steps' => [
                ['action' => 'press', 'target' => 'Adicionar obrigação', 'value' => null],
                ['action' => 'type', 'target' => 'amount', 'value' => '120,00'],
                ['action' => 'select', 'target' => 'type', 'value' => 'iva'],
                ['action' => 'click', 'target' => '#save', 'value' => null],
                ['action' => 'waitForText', 'target' => 'Criar despesa associada?', 'value' => null],
            ],
            'states' => ['demo'],
        ]], PagePlan::fromFile($this->dir.'/plan.json')->pages());
    }

    public function test_each_state_gets_only_the_pages_planned_for_it(): void
    {
        file_put_contents($this->dir.'/plan.json', json_encode(['pages' => [
            ['page' => 'obligations', 'path' => '/obligations'],
            ['page' => 'obligations/edit', 'path' => '/obligations', 'states' => ['demo'], 'steps' => [['click' => 'tbody tr button']]],
            ['page' => 'obligations/first-run', 'path' => '/obligations', 'states' => ['empty']],
        ]]));

        $plan = PagePlan::fromFile($this->dir.'/plan.json');

        $this->assertSame(['obligations', 'obligations/first-run'], array_column($plan->pagesFor('empty'), 'page'));
        $this->assertSame(['obligations', 'obligations/edit'], array_column($plan->pagesFor('demo'), 'page'));
    }

    public function test_it_names_each_image_by_page_and_width(): void
    {
        $this->assertSame('clients-history-desktop', PagePlan::imageName('clients/history', 'desktop'));
        $this->assertSame('dashboard-phone', PagePlan::imageName('dashboard', 'phone'));
    }

    public function test_each_state_gets_its_own_image_names(): void
    {
        $this->assertSame('empty-obligations-desktop', PagePlan::screenshotName('empty', 'obligations', 'desktop'));
        $this->assertSame('demo-obligations-phone', PagePlan::screenshotName('demo', 'obligations', 'phone'));
    }

    public function test_an_unknown_state_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('empty, demo');

        PagePlan::screenshotName('seeded', 'obligations', 'desktop');
    }

    public function test_a_missing_plan_fails_with_its_path(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No plan of pages at '.$this->dir.'/plan.json');

        PagePlan::fromFile($this->dir.'/plan.json');
    }

    public function test_a_plan_that_is_not_json_fails(): void
    {
        file_put_contents($this->dir.'/plan.json', '{not json');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not valid JSON');

        PagePlan::fromFile($this->dir.'/plan.json');
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function malformedPlans(): array
    {
        return [
            'no pages key' => [['routes' => []], 'must have a "pages" list'],
            'empty pages' => [['pages' => []], 'lists no pages'],
            'page is not an object' => [['pages' => ['/dashboard']], 'page 1 must be an object'],
            'missing page label' => [['pages' => [['path' => '/dashboard']]], 'page 1 needs a "page" label'],
            'missing path' => [['pages' => [['page' => 'dashboard']]], 'page 1 needs a "path"'],
            'path without a slash' => [['pages' => [['page' => 'dashboard', 'path' => 'dashboard']]], 'page 1 needs a "path" that starts with /'],
            'labels that share an image name' => [['pages' => [
                ['page' => 'Clients/Show', 'path' => '/a'],
                ['page' => 'clients-show', 'path' => '/b'],
            ]], 'page 2 ("clients-show") would overwrite the images of page 1'],
            'path to another host' => [['pages' => [['page' => 'x', 'path' => '//evil.test/x']]], 'page 1 needs a "path" that starts with /'],
            'steps that are not a list' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => ['press' => 'Guardar']]]], 'page 1 needs "steps" as a list'],
            'step with no action' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['hover' => '#a']]]]], 'page 1, step 1 needs exactly one action'],
            'step with two actions' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => 'A', 'click' => '#b']]]]], 'step 1 needs exactly one action'],
            'step with an unknown key' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => 'A', 'wait' => 3]]]]], 'step 1 has unknown keys: wait'],
            'step with an empty target' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => ' ']]]]], 'step 1 needs a text for "press"'],
            'type with no value' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => 'A'], ['type' => 'amount']]]]], 'step 2 ("type") needs a "value"'],
            'press with a value' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => 'A', 'value' => 'b']]]]], 'step 1 ("press") takes no "value"'],
            'unknown state' => [['pages' => [['page' => 'x', 'path' => '/x', 'states' => ['seeded']]]], 'page 1 needs "states" as a list of: empty, demo'],
            'no states' => [['pages' => [['page' => 'x', 'path' => '/x', 'states' => []]]], 'page 1 needs "states" as a list of'],
            'states that are not text' => [['pages' => [['page' => 'x', 'path' => '/x', 'states' => [['demo']]]]], 'page 1 needs "states" as a list of'],
        ];
    }

    #[DataProvider('malformedPlans')]
    public function test_a_malformed_plan_fails_with_a_clear_message(mixed $content, string $message): void
    {
        file_put_contents($this->dir.'/plan.json', json_encode($content));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        PagePlan::fromFile($this->dir.'/plan.json');
    }
}
