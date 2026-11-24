<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

final class LintFixtureBadController extends Controller
{
    public function store(): void
    {
        DB::transaction(static fn () => null);
    }
}
