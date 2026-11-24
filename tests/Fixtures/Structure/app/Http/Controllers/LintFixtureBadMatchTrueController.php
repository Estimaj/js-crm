<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadMatchTrueController extends Controller
{
    public function index(object $time): string
    {
        return match (true) {
            $time->hour < 12 => 'Bom dia',
            default => 'Boa tarde',
        };
    }
}
