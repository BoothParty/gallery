<?php

namespace App\Providers;

use App\Http\Controllers\OAuth\ConsentController;
use App\Mcp\Servers\GalleryServer;
use Carbon\CarbonInterval;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Notion\Notion;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Zoho\Provider as ZohoProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Notion::class, fn (): Notion => Notion::createWithPsrImplementations(
            new GuzzleClient([
                'timeout' => (int) config('services.notion.timeout'),
                'connect_timeout' => 3,
            ]),
            new HttpFactory,
            (string) config('services.notion.token'),
        ));

        // Only the routes an AI client needs are declared, in routes/ai.php.
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
        $this->app->when(ConsentController::class)
            ->needs(StatefulGuard::class)
            ->give(fn (): StatefulGuard => Auth::guard('web'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('zoho', ZohoProvider::class);
        });

        /**
         * Passport only signs AI agents in to the MCP server (routes/ai.php);
         * the API keeps its Sanctum tokens. An agent renews its access token
         * by itself, and asks for consent again after a month unused.
         */
        Passport::authorizationView('oauth.authorize');
        Passport::tokensCan([GalleryServer::WRITE_SCOPE => 'Create and edit galleries']);
        Passport::tokensExpireIn(CarbonInterval::day());
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));

        /**
         * Guests at the same event typically share one public IP (the venue's
         * wifi), so keying on the IP alone would let them throttle each
         * other. Scoping the key to the party as well as the IP means the
         * quota is per event, not just per network.
         *
         * The key uses the raw route parameter rather than a resolved
         * `Party` model because `ThrottleRequests` is prioritised ahead of
         * `SubstituteBindings` in the middleware pipeline, so the binding has
         * not run yet. That raw value is exactly the identifier the public
         * gallery is addressed by: `Party::getRouteKeyName()` returns
         * `name`. The throttling bucket is therefore just as discriminating
         * as the public URL itself — no more, no less. `parties.name` now
         * carries a unique index, so no two parties can share a bucket.
         */
        RateLimiter::for('party-download', function (Request $request): Limit {
            $party = (string) $request->route('party');

            return Limit::perMinute(30)->by($request->ip().':'.$party);
        });

        /**
         * Sharing a selection fetches one picture per file, so the ceiling sits
         * well above the download limiter. The key carries the party because
         * guests of one venue usually share a single wifi address.
         */
        RateLimiter::for('party-picture', function (Request $request): Limit {
            $party = (string) $request->route('party');

            return Limit::perMinute(240)->by($request->ip().':'.$party);
        });

        /**
         * Editing a gallery is a rare gesture; the ceiling exists only to bound
         * abuse. Keyed like its neighbours, by address and party.
         */
        RateLimiter::for('party-metadata', function (Request $request): Limit {
            $party = (string) $request->route('party');

            return Limit::perMinute(20)->by($request->ip().':'.$party);
        });

        /**
         * A heart is a click, so a client browsing quickly sends many; the
         * ceiling only bounds abuse. Keyed by address and link token.
         */
        RateLimiter::for('frame-favorites', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip().':'.(string) $request->route('frameLink'));
        });

        /**
         * A client sends the studio a request or two; the ceiling only
         * bounds abuse. Keyed by address and link token.
         */
        RateLimiter::for('frame-requests', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip().':'.(string) $request->route('frameLink'));
        });

        /**
         * Every phone in the room polls this endpoint, so the ceiling is per
         * event rather than per device: eighty guests at the fastest cadence
         * spend 480 of it. Keyed like its neighbours, by address and party,
         * because the guests of one venue share a single wifi address.
         */
        RateLimiter::for('party-state', function (Request $request): Limit {
            $party = (string) $request->route('party');

            return Limit::perMinute(600)->by($request->ip().':'.$party);
        });

        /**
         * The API as the n8n nodes consume it, exported to openapi.json (see
         * OpenApiDocumentTest): the token-authenticated routes only, since the
         * Documenso webhook and the gallery's probe answer other callers. The
         * title and server are fixed so the export reads the same everywhere.
         */
        Scramble::configure()
            ->routes(fn (Route $route): bool => Str::startsWith($route->uri, 'api/')
                && $route->uri !== 'api/user'
                && in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->info->title = 'BoothParty API';
                $openApi->servers = [new Server('/api')];
                $openApi->secure(SecurityScheme::http('bearer'));
            });
    }
}
