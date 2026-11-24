<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadIfController extends Controller
{
    public function index(object $time): string
    {
        if ($time->hour < 12) {
            return 'Bom dia';
        }

        return 'Boa tarde';
    }
}
