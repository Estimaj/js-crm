<?php

declare(strict_types=1);

namespace App\Services\Stock;

use Illuminate\{Http\Request, Support\Str};

final class LintFixtureGroupedImportService
{
    public function handle(Request $request): string
    {
        return Str::lower('');
    }
}
