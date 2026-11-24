<?php

declare(strict_types=1);

namespace App\Services\Stock;

use Illuminate\Routing\SortedMiddleware;

// A service that extends a *Middleware class is still a service, so it reports nothing.
final class LintFixtureMiddlewareService extends SortedMiddleware {}
