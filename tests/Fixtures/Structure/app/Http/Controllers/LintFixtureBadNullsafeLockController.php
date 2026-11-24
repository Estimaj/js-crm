<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadNullsafeLockController extends Controller
{
    public function store(?object $query): void
    {
        $query?->lockForUpdate();
    }
}
