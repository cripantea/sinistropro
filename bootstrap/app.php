<?php

use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            // Cambio o reset della password = le altre sessioni (e i cookie "ricordami") non valgono più.
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \App\Http\Middleware\EnsureUserIsActive::class,
            \App\Http\Middleware\EnsurePasswordCambiata::class,
            \App\Http\Middleware\EnsureTenantHasAccess::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Cookie scritti dal browser (consenso ai cookie, pixel Meta): non cifrati, li legge la Conversions API.
        $middleware->encryptCookies(except: ['sp-consenso', '_fbp', '_fbc']);

        // Alias middleware registrabili nei route group.
        $middleware->alias([
            'superadmin' => EnsureSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API, e "abort" nelle chiamate dell'app (axios): errore in JSON col messaggio leggibile
        // (prima arrivava una pagina HTML e a schermo restava solo "Invio non riuscito"). La validazione resta com'era.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, \Throwable $e) => $request->is('api/*')
                || ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $request->expectsJson() && ! $request->header('X-Inertia')),
        );
    })->create();
