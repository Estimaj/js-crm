<?php

namespace Tests\Unit;

use App\Support\CategoryPalette;
use PHPUnit\Framework\TestCase;

/**
 * The colour rule on plain values: no database, no framework.
 */
class CategoryPaletteTest extends TestCase
{
    /** @return list<string> the background hex of every colour, in palette order */
    private function backgrounds(): array
    {
        return array_column(CategoryPalette::colours(), 'background');
    }

    public function test_the_palette_holds_forty_distinct_colours_in_ten_families_of_four_shades(): void
    {
        $colours = CategoryPalette::colours();

        $this->assertCount(40, $colours);
        $this->assertCount(40, array_unique($this->backgrounds()));
        $this->assertCount(10, array_unique(array_column($colours, 'family')));

        foreach ($colours as $colour) {
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $colour['background']);
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $colour['text']);
        }
    }

    public function test_the_order_is_the_base_shades_then_deep_light_and_dark_each_in_family_order(): void
    {
        $colours = CategoryPalette::colours();
        $families = ['sage', 'mocha', 'amber', 'stone', 'clay', 'moss', 'teal', 'slate', 'rose', 'plum'];

        foreach (['base', 'deep', 'light', 'dark'] as $group => $shade) {
            $slice = array_slice($colours, $group * 10, 10);

            $this->assertSame($families, array_column($slice, 'family'));
            $this->assertSame(array_fill(0, 10, $shade), array_column($slice, 'shade'));
        }
    }

    public function test_the_first_four_base_shades_are_the_tints_the_services_page_used(): void
    {
        $this->assertSame(
            [['#eef4ed', '#4f6b4e'], ['#f4eee7', '#7a5438'], ['#f9f1e5', '#7d5a17'], ['#f1eeea', '#5f564f']],
            array_map(fn (array $colour) => [$colour['background'], $colour['text']], array_slice(CategoryPalette::colours(), 0, 4)),
        );
    }

    public function test_the_first_category_takes_the_first_colour(): void
    {
        $this->assertSame(CategoryPalette::colours()[0], CategoryPalette::next([]));
    }

    public function test_each_new_category_takes_the_first_colour_nobody_uses(): void
    {
        $backgrounds = $this->backgrounds();

        foreach ([1, 2, 9, 10, 25, 39] as $used) {
            $this->assertSame(CategoryPalette::colours()[$used], CategoryPalette::next(array_slice($backgrounds, 0, $used)));
        }
    }

    public function test_a_free_colour_in_the_middle_is_taken_before_a_later_one(): void
    {
        $backgrounds = $this->backgrounds();
        unset($backgrounds[3]);

        $this->assertSame(CategoryPalette::colours()[3], CategoryPalette::next($backgrounds));
    }

    public function test_the_forty_first_category_takes_the_colour_the_fewest_categories_use(): void
    {
        $backgrounds = $this->backgrounds();
        // Every colour is used once, and all but the 12th are used a second time.
        $inUse = [...$backgrounds, ...array_values(array_diff_key($backgrounds, [11 => true]))];

        $this->assertSame(CategoryPalette::colours()[11], CategoryPalette::next($inUse));
    }

    public function test_ties_go_to_the_colour_earlier_in_palette_order(): void
    {
        $this->assertSame(CategoryPalette::colours()[0], CategoryPalette::next($this->backgrounds()));

        $twice = [...$this->backgrounds(), ...$this->backgrounds()];
        $this->assertSame(CategoryPalette::colours()[0], CategoryPalette::next($twice));

        // The first colour is now used three times, so the second is the earliest of the least used.
        $this->assertSame(CategoryPalette::colours()[1], CategoryPalette::next([...$twice, $this->backgrounds()[0]]));
    }

    public function test_the_least_used_colour_wins_over_an_earlier_one_used_more(): void
    {
        $backgrounds = $this->backgrounds();
        $inUse = [...$backgrounds, $backgrounds[0], $backgrounds[1], $backgrounds[2]];

        // Colours 4 to 40 are used once; the earliest of them is the fourth.
        $this->assertSame(CategoryPalette::colours()[3], CategoryPalette::next($inUse));
    }
}
