<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LintFixtureGoodModel;
use Illuminate\Routing\Controller;

final class LintFixtureBadStaticLockController extends Controller
{
    public function store(): void
    {
        LintFixtureGoodModel::lockForUpdate()->get();
    }
}
