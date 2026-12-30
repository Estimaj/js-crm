<?php

namespace Tests\Feature\Activity;

use App\Models\ActivityEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActivityEntryAddressTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string}> */
    public static function connections(): array
    {
        return [
            'from a Cloudflare IPv4 address' => ['172.71.10.20', '203.0.113.7', '203.0.113.7'],
            'from a Cloudflare IPv6 address' => ['2a06:98c0:1234::1', '2001:db8::7', '2001:db8::7'],
            // Cloudflare adds the visitor to the end of whatever the visitor sent.
            'with an address the visitor made up' => ['172.71.10.20', '198.51.100.9, 203.0.113.7', '203.0.113.7'],
            'from anywhere else' => ['198.51.100.20', '203.0.113.7', '198.51.100.20'],
            'from just outside a range' => ['172.72.0.1', '203.0.113.7', '172.72.0.1'],
            'from a private address' => ['10.0.0.1', '203.0.113.7', '10.0.0.1'],
        ];
    }

    #[DataProvider('connections')]
    public function test_the_visitors_address_is_taken_from_cloudflare_only(string $connection, string $forwardedFor, string $recorded): void
    {
        $this->actingAs(User::factory()->create())
            ->withServerVariables(['REMOTE_ADDR' => $connection])
            ->withHeader('X-Forwarded-For', $forwardedFor)
            ->get('/suppliers')
            ->assertOk();

        $this->assertSame($recorded, ActivityEntry::query()->sole()->ip_address);
    }

    /** Only the address is taken: the host and the scheme stay those of the connection. */
    public function test_nothing_but_the_address_is_taken_from_cloudflare(): void
    {
        $this->actingAs(User::factory()->create())
            ->withServerVariables(['REMOTE_ADDR' => '172.71.10.20'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.7',
                'X-Forwarded-Host' => 'elsewhere.example',
                'X-Forwarded-Proto' => 'https',
            ])
            ->get('/suppliers')
            ->assertOk();

        $this->assertSame('203.0.113.7', request()->ip());
        $this->assertSame('localhost', request()->getHost());
        $this->assertFalse(request()->isSecure());
    }
}
