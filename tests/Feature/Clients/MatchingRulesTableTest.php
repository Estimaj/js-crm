<?php

namespace Tests\Feature\Clients;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The server column of the decision table in tests/Fixtures/matching-rules.json. Each row stores one Client, posts what
 * staff typed to POST /clients/duplicate-check and compares the flag for the row's kind with the table. The picker's
 * column is checked by resources/js/lib/matching-rules.test.ts, from the same rows.
 */
class MatchingRulesTableTest extends TestCase
{
    use RefreshDatabase;

    private const REASONS = ['intended', 'known gap', 'known bug'];

    /** @return array{description: string, rows: list<array<string, mixed>>} */
    private static function table(): array
    {
        $path = dirname(__DIR__, 2).'/Fixtures/matching-rules.json';

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function rows(): array
    {
        $cases = [];

        foreach (self::table()['rows'] as $row) {
            $cases[$row['id']] = [$row];
        }

        return $cases;
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rows')]
    public function test_the_server_answers_each_row_as_the_table_says(array $row): void
    {
        $user = User::factory()->create();
        Client::factory()->create(['name' => $row['storedName'], 'phone' => $row['storedPhone']]);

        $isName = $row['kind'] === 'name';
        $body = $isName ? ['name' => $row['typedName']] : ['phone' => $row['typedPhone']];
        $flag = $isName ? 'name' : 'phone';

        $answer = $this->actingAs($user)
            ->postJson('/clients/duplicate-check', $body)
            ->assertOk()
            ->json($flag);

        $this->assertSame(
            $row['server'],
            $answer,
            "Row {$row['id']} ({$row['reason']}): the server's verdict differs from the table. If a change caused it, update the row in tests/Fixtures/matching-rules.json and the entry in docs/tech-debt.md in the same change.",
        );
    }

    public function test_every_row_has_a_known_kind_reason_and_shape(): void
    {
        $rows = self::table()['rows'];
        $ids = array_column($rows, 'id');

        $this->assertSame(count($ids), count(array_unique($ids)), 'Row ids must be unique.');

        foreach ($rows as $row) {
            $this->assertContains($row['kind'], ['name', 'phone'], "Row {$row['id']}: kind must be name or phone.");
            $this->assertContains($row['reason'], self::REASONS, "Row {$row['id']}: reason must be intended, known gap or known bug.");

            if ($row['kind'] === 'name') {
                $this->assertNotNull($row['typedName'], "Row {$row['id']}: a name row needs a typed name.");
                $this->assertNull($row['typedPhone'], "Row {$row['id']}: a name row has no typed phone.");
                $this->assertNull($row['storedPhone'], "Row {$row['id']}: a name row has no stored phone.");
            } else {
                $this->assertNotNull($row['typedPhone'], "Row {$row['id']}: a phone row needs a typed phone.");
                $this->assertNull($row['typedName'], "Row {$row['id']}: a phone row has no typed name.");
                $this->assertNotNull($row['storedPhone'], "Row {$row['id']}: a phone row needs a stored phone.");
            }
        }
    }
}
