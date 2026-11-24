<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;

final class LintFixtureBadMatchController extends Controller
{
    public function index(object $time): string
    {
        return match ($time->hour) {
            default => 'Bom dia',
        };
    }
}
