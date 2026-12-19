<?php

declare(strict_types=1);

use App\Auth\SessionEnded;
use App\Exceptions\ActionRefused;
use App\Http\Middleware\EnterTenant;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Route-model binding of tenant models needs the tenant to be current first.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnterTenant::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Inertia requests can't follow a redirect to the login page without losing the
        // page the person is on, so the frontend gets a 401 and asks them to log in again.
        // A CSRF failure there means the session has gone too.
        $exceptions->dontReport(ActionRefused::class);

        // A broken business rule is answered like a failed form field, so the page shows
        // the message where the person is.
        $exceptions->render(function (ActionRefused $refused, Request $request) {
            return $request->expectsJson()
                ? response()->json(['message' => $refused->getMessage(), 'errors' => ['action' => [$refused->getMessage()]]], 422)
                : back()->withInput()->withErrors(['action' => $refused->getMessage()]);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            return $request->inertia() ? SessionEnded::response() : null;
        });
        $exceptions->render(function (HttpException $exception, Request $request) {
            return $request->inertia() && $exception->getPrevious() instanceof TokenMismatchException ? SessionEnded::response() : null;
        });
    })->create();
