<?php

use App\Http\Controllers\OAuth\ConsentController;
use App\Http\Middleware\RecordMcpTokenUse;
use App\Mcp\Servers\GalleryServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;

/**
 * Discovery and self-registration of the AI clients that sign in with OAuth.
 * Registering is public by design and writes a row, hence the ceiling; what a
 * client gets out of it is only the right to ask a team member for consent.
 */
Route::middleware('throttle:30,1')->group(function (): void {
    Mcp::oauthRoutes();
});

/**
 * Passport's own routes, under the names it and the discovery above look up,
 * with the consent pages answering in place of its controllers.
 */
Route::prefix('oauth')->name('passport.')->group(function (): void {
    Route::post('token', [AccessTokenController::class, 'issueToken'])
        ->middleware('throttle')
        ->name('token');

    Route::middleware('web')->name('authorizations.')->group(function (): void {
        Route::get('authorize', [ConsentController::class, 'authorize'])->name('authorize');
        Route::post('authorize', [ConsentController::class, 'approve'])->middleware('auth')->name('approve');
        Route::delete('authorize', [ConsentController::class, 'deny'])->middleware('auth')->name('deny');
    });
});

/**
 * The app as AI agents drive it, signed in with OAuth only: the personal
 * Sanctum tokens open the API, not this. Kept out of the `api/` prefix, whose
 * routes are exported to openapi.json for the n8n nodes.
 */
Mcp::web('/mcp', GalleryServer::class)
    ->middleware(['auth:api', 'throttle:120,1', RecordMcpTokenUse::class])
    ->name('mcp.gallery');
