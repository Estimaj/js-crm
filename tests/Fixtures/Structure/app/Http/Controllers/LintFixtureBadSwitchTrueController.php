<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadSwitchTrueController extends Controller
{
    public function index(object $time): string
    {
        switch (true) {
            case $time->hour < 12:
                return 'Bom dia';
            default:
                return 'Boa tarde';
        }
    }
}
