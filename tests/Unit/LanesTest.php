<?php

namespace Tests\Unit;

use App\Support\Lanes;
use PHPUnit\Framework\TestCase;

class LanesTest extends TestCase
{
    public function test_appointments_that_only_touch_share_no_lanes(): void
    {
        $lanes = Lanes::assign([1 => ['start' => 600, 'end' => 660], 2 => ['start' => 660, 'end' => 720]]);

        $this->assertSame(['lane' => 0, 'lanes' => 1], $lanes[1]);
        $this->assertSame(['lane' => 0, 'lanes' => 1], $lanes[2]);
    }

    public function test_overlapping_appointments_sit_side_by_side(): void
    {
        $lanes = Lanes::assign([1 => ['start' => 600, 'end' => 720], 2 => ['start' => 630, 'end' => 660], 3 => ['start' => 660, 'end' => 700]]);

        $this->assertSame(['lane' => 0, 'lanes' => 2], $lanes[1]);
        $this->assertSame(['lane' => 1, 'lanes' => 2], $lanes[2]);
        $this->assertSame(['lane' => 1, 'lanes' => 2], $lanes[3]);
    }

    public function test_a_later_group_starts_over(): void
    {
        $lanes = Lanes::assign([1 => ['start' => 600, 'end' => 660], 2 => ['start' => 630, 'end' => 690], 3 => ['start' => 800, 'end' => 860]]);

        $this->assertSame(['lane' => 0, 'lanes' => 1], $lanes[3]);
    }
}
