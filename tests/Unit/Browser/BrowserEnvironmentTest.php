<?php

namespace Tests\Unit\Browser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Browser\BrowserEnvironment;

class BrowserEnvironmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->clearSailFlag();
    }

    protected function tearDown(): void
    {
        $this->clearSailFlag();

        parent::tearDown();
    }

    public function test_sail_is_seen_when_the_flag_is_set_in_the_shell(): void
    {
        putenv('LARAVEL_SAIL=1');

        $this->assertTrue(BrowserEnvironment::runningInSail());
    }

    public function test_sail_is_seen_when_the_flag_is_in_the_environment_array(): void
    {
        $_ENV['LARAVEL_SAIL'] = '1';

        $this->assertTrue(BrowserEnvironment::runningInSail());
    }

    public function test_sail_is_not_seen_when_the_flag_is_unset(): void
    {
        $this->assertFalse(BrowserEnvironment::runningInSail());
    }

    public function test_sail_is_not_seen_when_the_flag_is_not_one(): void
    {
        putenv('LARAVEL_SAIL=0');
        $_ENV['LARAVEL_SAIL'] = 'yes';

        $this->assertFalse(BrowserEnvironment::runningInSail());
    }

    #[DataProvider('baseUrlCases')]
    public function test_the_base_url_is_the_app_url_unless_an_override_is_set(string $appUrl, string|false|null $override, string $expected): void
    {
        $this->assertSame($expected, BrowserEnvironment::baseUrl($appUrl, $override));
    }

    public static function baseUrlCases(): array
    {
        return [
            'no override' => ['http://localhost:8000', false, 'http://localhost:8000'],
            'null override' => ['http://localhost:8000', null, 'http://localhost:8000'],
            'empty override' => ['http://localhost:8000', '', 'http://localhost:8000'],
            'override replaces the app url' => ['http://localhost:8000', 'http://host.docker.internal:8000', 'http://host.docker.internal:8000'],
            'trailing slashes are removed' => ['http://localhost:8000/', 'http://host.docker.internal:8000/', 'http://host.docker.internal:8000'],
        ];
    }

    private function clearSailFlag(): void
    {
        putenv('LARAVEL_SAIL');
        unset($_ENV['LARAVEL_SAIL']);
    }
}
