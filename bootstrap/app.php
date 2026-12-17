<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Laravel sorts route middleware by priority, which would run `auth` before HandleInertiaRequests.
        // Running it first applies the private cache policy to guest redirects and refuses stale-session writes before `auth`.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: HandleInertiaRequests::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A failed registration must not copy the invite token into the session as old input (release prep R1). The
        // form keeps the token in its own state.
        $exceptions->dontFlash(['invite']);

        // Exception responses rendered outside HandleInertiaRequests, such as CSRF 419, are never stored either.
        $exceptions->respond(fn (Response $response) => HandleInertiaRequests::withPrivateCachePolicy($response));
    })->create();
