<?php

namespace App\Support;

/**
 * The fixed palette of 40 colours a Service category gets when it is created, and the rule that picks one.
 *
 * The palette has ten families in four shades. Its order is the assignment order: the base shade of each family first,
 * so the first ten colours come from ten different families, then the deep shades, the light ones and the dark ones,
 * each group in family order. Each colour has a background and a text colour, in hex. A category stores the two hex
 * values it was given, so a later change to this palette never recolours an existing category.
 */
final class CategoryPalette
{
    /**
     * In assignment order: family, shade, background, text.
     *
     * @var list<array{family: string, shade: string, background: string, text: string}>
     */
    private const COLOURS = [
        ['family' => 'sage', 'shade' => 'base', 'background' => '#eef4ed', 'text' => '#4f6b4e'],
        ['family' => 'mocha', 'shade' => 'base', 'background' => '#f4eee7', 'text' => '#7a5438'],
        ['family' => 'amber', 'shade' => 'base', 'background' => '#f9f1e5', 'text' => '#7d5a17'],
        ['family' => 'stone', 'shade' => 'base', 'background' => '#f1eeea', 'text' => '#5f564f'],
        ['family' => 'clay', 'shade' => 'base', 'background' => '#f8ece6', 'text' => '#8a4b32'],
        ['family' => 'moss', 'shade' => 'base', 'background' => '#f0f4e4', 'text' => '#5a6a2b'],
        ['family' => 'teal', 'shade' => 'base', 'background' => '#e6f2f1', 'text' => '#2f6663'],
        ['family' => 'slate', 'shade' => 'base', 'background' => '#eaeef4', 'text' => '#4a5a6e'],
        ['family' => 'rose', 'shade' => 'base', 'background' => '#f9eef1', 'text' => '#8a4a5c'],
        ['family' => 'plum', 'shade' => 'base', 'background' => '#f2ecf6', 'text' => '#6b4a7a'],
        ['family' => 'sage', 'shade' => 'deep', 'background' => '#e2ece2', 'text' => '#3f5c4a'],
        ['family' => 'mocha', 'shade' => 'deep', 'background' => '#ebe0d4', 'text' => '#6b4a30'],
        ['family' => 'amber', 'shade' => 'deep', 'background' => '#f0e2c4', 'text' => '#6e4f12'],
        ['family' => 'stone', 'shade' => 'deep', 'background' => '#e4dfd9', 'text' => '#4f4740'],
        ['family' => 'clay', 'shade' => 'deep', 'background' => '#efd6c7', 'text' => '#743d27'],
        ['family' => 'moss', 'shade' => 'deep', 'background' => '#dfe8c6', 'text' => '#4a5a20'],
        ['family' => 'teal', 'shade' => 'deep', 'background' => '#d1e8e6', 'text' => '#24524f'],
        ['family' => 'slate', 'shade' => 'deep', 'background' => '#d9e1eb', 'text' => '#3b4a5c'],
        ['family' => 'rose', 'shade' => 'deep', 'background' => '#f0d9e0', 'text' => '#74394a'],
        ['family' => 'plum', 'shade' => 'deep', 'background' => '#e4d7ec', 'text' => '#583a66'],
        ['family' => 'sage', 'shade' => 'light', 'background' => '#f5f9f3', 'text' => '#5d7a5a'],
        ['family' => 'mocha', 'shade' => 'light', 'background' => '#faf6f1', 'text' => '#8a6447'],
        ['family' => 'amber', 'shade' => 'light', 'background' => '#fcf7ee', 'text' => '#8c6a25'],
        ['family' => 'stone', 'shade' => 'light', 'background' => '#f8f6f3', 'text' => '#6e655d'],
        ['family' => 'clay', 'shade' => 'light', 'background' => '#fcf4ef', 'text' => '#9c5d40'],
        ['family' => 'moss', 'shade' => 'light', 'background' => '#f8faf1', 'text' => '#687a36'],
        ['family' => 'teal', 'shade' => 'light', 'background' => '#f3faf9', 'text' => '#3c7a76'],
        ['family' => 'slate', 'shade' => 'light', 'background' => '#f5f7fa', 'text' => '#5b6c82'],
        ['family' => 'rose', 'shade' => 'light', 'background' => '#fcf6f8', 'text' => '#9c5b6c'],
        ['family' => 'plum', 'shade' => 'light', 'background' => '#f9f6fb', 'text' => '#7f5f92'],
        ['family' => 'sage', 'shade' => 'dark', 'background' => '#d6e4d4', 'text' => '#35503e'],
        ['family' => 'mocha', 'shade' => 'dark', 'background' => '#e3d4c3', 'text' => '#5e4128'],
        ['family' => 'amber', 'shade' => 'dark', 'background' => '#e8d7aa', 'text' => '#5f430c'],
        ['family' => 'stone', 'shade' => 'dark', 'background' => '#d8d1c9', 'text' => '#3f3832'],
        ['family' => 'clay', 'shade' => 'dark', 'background' => '#e7c3ae', 'text' => '#5f2e1c'],
        ['family' => 'moss', 'shade' => 'dark', 'background' => '#cfdcab', 'text' => '#3a4a14'],
        ['family' => 'teal', 'shade' => 'dark', 'background' => '#bcdcd8', 'text' => '#1b4140'],
        ['family' => 'slate', 'shade' => 'dark', 'background' => '#c8d4e2', 'text' => '#2e3b4b'],
        ['family' => 'rose', 'shade' => 'dark', 'background' => '#e6c3cd', 'text' => '#5f2a38'],
        ['family' => 'plum', 'shade' => 'dark', 'background' => '#d2bfdf', 'text' => '#442c52'],
    ];

    /**
     * Every colour in assignment order.
     *
     * @return list<array{family: string, shade: string, background: string, text: string}>
     */
    public static function colours(): array
    {
        return self::COLOURS;
    }

    /**
     * The colour a new category gets: the first in palette order that no category uses, and when all of them are in
     * use, the one the fewest categories use, with ties going to the earlier colour.
     *
     * A colour is identified by its background hex. Pass the background of every category, archived ones included,
     * one entry per category, so a colour used twice appears twice.
     *
     * @param  list<string>  $inUse  the background hex of each existing category
     * @return array{family: string, shade: string, background: string, text: string}
     */
    public static function next(array $inUse): array
    {
        $uses = array_count_values($inUse);

        $chosen = self::COLOURS[0];
        $fewest = PHP_INT_MAX;

        foreach (self::COLOURS as $colour) {
            $count = $uses[$colour['background']] ?? 0;

            if ($count === 0) {
                return $colour;
            }

            if ($count < $fewest) {
                $fewest = $count;
                $chosen = $colour;
            }
        }

        return $chosen;
    }
}
