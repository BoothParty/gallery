<?php

use App\Http\Middleware\EnsurePartyHost;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Le conteneur n'est jamais joint directement : le port 80 n'est pas
        // publié, seul le kamal-proxy du même réseau Docker parle à l'app. Sans
        // ça, Laravel ignore X-Forwarded-Proto et génère des URL absolues en
        // http:// sur une page servie en https:// (assets bloqués en contenu
        // mixte, redirections qui sortent du HTTPS).
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'party.host' => EnsurePartyHost::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        /*
         * Documenso is the only service the app calls through the HTTP client:
         * its failures reach JSON callers as a readable 502 rather than a 500.
         * They are still reported.
         */
        $exceptions->render(function (RequestException|ConnectionException $exception, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $exception instanceof RequestException
                    ? "Documenso turned the request down (HTTP {$exception->response->status()})."
                    : 'Documenso is not answering. Try again in a moment.',
            ], 502);
        });
    })->create();
