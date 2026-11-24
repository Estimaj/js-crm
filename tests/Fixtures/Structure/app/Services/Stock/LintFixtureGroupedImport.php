<?php

declare(strict_types=1);

namespace App\Services\Stock;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class LintFixtureGroupedImport
{
    public function handle(Request $request): string
    {
        return Str::lower('');
    }
}
