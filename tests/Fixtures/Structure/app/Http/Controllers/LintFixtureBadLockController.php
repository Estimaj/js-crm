<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadLockController extends Controller
{
    public function store(object $query): void
    {
        $query->lockForUpdate();
    }
}
