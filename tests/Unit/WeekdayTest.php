<?php

namespace Tests\Unit;

use App\Enums\Weekday;
use PHPUnit\Framework\TestCase;

class WeekdayTest extends TestCase
{
    public function test_the_week_runs_monday_to_sunday_by_iso_number(): void
    {
        $this->assertSame(
            ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'],
            array_map(fn (int $iso) => Weekday::from($iso)->label(), range(1, 7)),
        );
        $this->assertSame(1, Weekday::Monday->value);
        $this->assertSame(7, Weekday::Sunday->value);
        $this->assertCount(7, Weekday::cases());
    }
}
