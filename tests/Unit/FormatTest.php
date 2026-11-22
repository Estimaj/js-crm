<?php

namespace Tests\Unit;

use App\Support\Format;
use App\Support\QuantityUnit;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_money_is_shown_with_portuguese_separators_and_a_euro_sign()
    {
        // 1 € is 1000 thousandths (ADR 0002).
        $this->assertSame("1.234,50\u{00A0}€", Format::money(1_234_500));
    }

    public function test_money_always_shows_two_decimals()
    {
        $this->assertSame("1,00\u{00A0}€", Format::money(1_000));
        $this->assertSame("0,00\u{00A0}€", Format::money(0));
    }

    public function test_money_groups_thousands_with_dots()
    {
        $this->assertSame("1.000.000,00\u{00A0}€", Format::money(1_000_000_000));
    }

    public function test_money_rounds_half_up_to_the_cent()
    {
        $this->assertSame("1.234,51\u{00A0}€", Format::money(1_234_505));
        $this->assertSame("1.234,50\u{00A0}€", Format::money(1_234_504));
    }

    public function test_negative_money_keeps_its_sign()
    {
        $this->assertSame("-1.234,50\u{00A0}€", Format::money(-1_234_500));
    }

    public function test_money_that_rounds_to_zero_has_no_sign()
    {
        $this->assertSame("0,00\u{00A0}€", Format::money(-4));
    }

    public function test_quantities_move_to_the_larger_unit_from_a_thousand_base_units()
    {
        // 1500 g is stored as 1_500_000 thousandths of a gram (ADR 0002).
        $this->assertSame("1,5\u{00A0}kg", Format::quantity(1_500_000, QuantityUnit::Grams));
        $this->assertSame("1\u{00A0}kg", Format::quantity(1_000_000, QuantityUnit::Grams));
        $this->assertSame("1,5\u{00A0}l", Format::quantity(1_500_000, QuantityUnit::Millilitres));
    }

    public function test_quantities_below_a_thousand_base_units_stay_in_the_base_unit()
    {
        $this->assertSame("250\u{00A0}g", Format::quantity(250_000, QuantityUnit::Grams));
        $this->assertSame("999,999\u{00A0}g", Format::quantity(999_999, QuantityUnit::Grams));
        $this->assertSame("6\u{00A0}ml", Format::quantity(6_000, QuantityUnit::Millilitres));
        $this->assertSame("0\u{00A0}g", Format::quantity(0, QuantityUnit::Grams));
    }

    public function test_units_are_counted_without_conversion()
    {
        $this->assertSame("3\u{00A0}un", Format::quantity(3_000, QuantityUnit::Units));
        $this->assertSame("0,5\u{00A0}un", Format::quantity(500, QuantityUnit::Units));
    }

    public function test_large_quantities_group_thousands_with_dots()
    {
        // 2500 kg is 2_500_000_000 thousandths of a gram.
        $this->assertSame("2.500\u{00A0}kg", Format::quantity(2_500_000_000, QuantityUnit::Grams));
    }

    public function test_negative_quantities_keep_their_sign()
    {
        $this->assertSame("-1,5\u{00A0}kg", Format::quantity(-1_500_000, QuantityUnit::Grams));
    }

    public function test_dates_are_shown_as_day_month_year_in_lisbon_time()
    {
        // 23:30 UTC on 1 July is already 2 July in Lisbon, which is on UTC+1 in summer.
        $this->assertSame('02/07/2026', Format::date(new DateTimeImmutable('2026-07-01 23:30:00', new DateTimeZone('UTC'))));
    }

    public function test_winter_dates_keep_their_day()
    {
        $this->assertSame('22/11/2026', Format::date(new DateTimeImmutable('2026-11-22 23:30:00', new DateTimeZone('UTC'))));
    }
}
