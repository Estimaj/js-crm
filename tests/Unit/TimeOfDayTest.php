<?php

namespace Tests\Unit;

use App\Enums\TimeOfDay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimeOfDayTest extends TestCase
{
    /** @return array<string, array{int, TimeOfDay}> */
    public static function hours(): array
    {
        return [
            'hour 0' => [0, TimeOfDay::Night],
            'hour 4' => [4, TimeOfDay::Night],
            'hour 5' => [5, TimeOfDay::Morning],
            'hour 11' => [11, TimeOfDay::Morning],
            'hour 12' => [12, TimeOfDay::Afternoon],
            'hour 19' => [19, TimeOfDay::Afternoon],
            'hour 20' => [20, TimeOfDay::Night],
            'hour 23' => [23, TimeOfDay::Night],
        ];
    }

    #[DataProvider('hours')]
    public function test_an_hour_maps_to_its_case(int $hour, TimeOfDay $expected): void
    {
        $this->assertSame($expected, TimeOfDay::fromHour($hour));
    }

    public function test_the_greetings(): void
    {
        $this->assertSame('Bom dia', TimeOfDay::Morning->label());
        $this->assertSame('Boa tarde', TimeOfDay::Afternoon->label());
        $this->assertSame('Boa noite', TimeOfDay::Night->label());
    }
}
