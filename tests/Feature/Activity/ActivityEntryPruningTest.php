<?php

namespace Tests\Feature\Activity;

use App\Models\ActivityEntry;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityEntryPruningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pruning_deletes_entries_older_than_30_days_and_keeps_the_rest(): void
    {
        $this->travelTo('2026-03-15 12:00:00');

        $this->entry('/a-year-old', '2025-03-15 12:00:00');
        $this->entry('/just-over', '2026-02-13 11:59:59');
        $this->entry('/thirty-days', '2026-02-13 12:00:00');
        $this->entry('/today', '2026-03-15 11:00:00');

        $this->artisan('model:prune', ['--model' => [ActivityEntry::class]])->assertSuccessful();

        $this->assertSame(['/thirty-days', '/today'], ActivityEntry::query()->orderBy('id')->pluck('address')->all());
    }

    public function test_the_schedule_prunes_activity_entries_every_day(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $prunes = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'model:prune'),
        ));

        $this->assertCount(1, $prunes);
        $this->assertStringContainsString(ActivityEntry::class, (string) $prunes[0]->command);
        $this->assertSame('0 0 * * *', $prunes[0]->expression);
    }

    private function entry(string $address, string $createdAt): void
    {
        ActivityEntry::query()->forceCreate([
            'user_id' => 1,
            'method' => 'GET',
            'address' => $address,
            'status' => 200,
            'duration_ms' => 1,
            'trimmed' => false,
            'truncated' => false,
            'created_at' => $createdAt,
        ]);
    }
}
