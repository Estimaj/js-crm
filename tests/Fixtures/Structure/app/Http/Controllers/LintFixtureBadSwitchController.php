<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadSwitchController extends Controller
{
    public function index(object $time): string
    {
        switch ($time->hour) {
            case 12:
                return 'Almoco';
            default:
                return 'Bom dia';
        }
    }
}
