<?php

namespace App\Support;

final class Like
{
    /**
     * A contains-pattern for `LIKE ? ESCAPE '!'`, with wildcards in the term escaped.
     */
    public static function contains(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
