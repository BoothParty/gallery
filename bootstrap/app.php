<?php

use App\Http\Middleware\EnsurePartyHost;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use League\OAuth2\Server\Exception\OAuthServerException;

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

        // Passport reports every expired token it turns down, which is how an
        // agent learns to renew it.
        $exceptions->dontReportWhen(
            fn (Throwable $e): bool => $e instanceof OAuthServerException && $e->getHttpStatusCode() < 500,
        );
    })->create();
