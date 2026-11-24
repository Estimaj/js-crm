<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadLeadingBackslashDbController extends Controller
{
    public function store(): void
    {
        \DB::transaction(static fn () => null);
    }
}
