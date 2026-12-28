<?php

namespace Tests\Unit;

use App\Support\SentryScrubber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SentryScrubberTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function texts(): array
    {
        return [
            'a search in a URL' => ['https://crm.test/clients?search=Ana%20Silva&page=2', 'https://crm.test/clients?search=[Filtered]&page=2'],
            'a query string on its own' => ['search=912345678', 'search=[Filtered]'],
            'a report search' => ['/reports?topic=fixas&q[fixas]=renda', '/reports?topic=fixas&q[fixas]=[Filtered]'],
            'an encoded report search' => ['/reports?q%5Bfixas%5D=renda#top', '/reports?q%5Bfixas%5D=[Filtered]#top'],
            'a password link' => ['/reset-password/abc?email=ana@example.test', '/reset-password/[Filtered]?email=[Filtered]'],
            'the reset route itself' => ['/reset-password/{token}', '/reset-password/{token}'],
            'other parameters' => ['/appointments?view=week&date=2026-12-01', '/appointments?view=week&date=2026-12-01'],
            'a parameter that only ends like one' => ['/x?research=1', '/x?research=1'],
            'a failed query' => [
                "SQLSTATE[HY000] (Connection: mysql, Host: db, Port: 3306, Database: crm, SQL: select * from `clients` where `name` like '%ana%' limit (1))",
                'SQLSTATE[HY000] (Connection: mysql, Host: db, Port: 3306, Database: crm, SQL: [Filtered])',
            ],
        ];
    }

    #[DataProvider('texts')]
    public function test_it_filters_typed_text(string $text, string $expected): void
    {
        $this->assertSame($expected, SentryScrubber::text($text));
    }
}
