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
            ['page' => 'clients/history', 'path' => '/clients/1'],
            ['page' => 'dashboard', 'path' => '/dashboard'],
        ], $plan->pages());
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
            'steps' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => [['press' => 'Guardar']]]]], 'page 1 has "steps". A plan lists pages only'],
            'empty steps' => [['pages' => [['page' => 'x', 'path' => '/x', 'steps' => []]]], 'A plan lists pages only'],
            'states' => [['pages' => [['page' => 'x', 'path' => '/x', 'states' => ['demo']]]], 'page 1 has "states". A plan lists pages only'],
            'path to another host' => [['pages' => [['page' => 'x', 'path' => '//evil.test/x']]], 'page 1 needs a "path" that starts with /'],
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
