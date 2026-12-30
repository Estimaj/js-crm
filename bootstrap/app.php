<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordActivity;
use App\Support\CloudflareRanges;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Through Cloudflare the connection comes from Cloudflare, which names the visitor in X-Forwarded-For. That
        // header alone is read, and only from Cloudflare's addresses.
        $middleware->trustProxies(at: CloudflareRanges::ALL, headers: Request::HEADER_X_FORWARDED_FOR);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            RecordActivity::class,
        ]);
        // Right inside the session, so it also records what the CSRF check and the rate limiters answer.
        $middleware->appendToPriorityList(after: StartSession::class, append: RecordActivity::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
    })->create();
