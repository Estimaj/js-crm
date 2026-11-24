<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadNullsafeController extends Controller
{
    public function index(?object $time): string
    {
        return $time?->hour < 12 ? 'Bom dia' : 'Boa tarde';
    }
}
