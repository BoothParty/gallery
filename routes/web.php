<?php

use App\Http\Controllers\Admin\CanvaConnectionController as AdminCanvaConnectionController;
use App\Http\Controllers\Admin\ConnectedAppController as AdminConnectedAppController;
use App\Http\Controllers\Admin\ContractController as AdminContractController;
use App\Http\Controllers\Admin\FrameController as AdminFrameController;
use App\Http\Controllers\Admin\FrameLinkController as AdminFrameLinkController;
use App\Http\Controllers\Admin\FrameOptionController as AdminFrameOptionController;
use App\Http\Controllers\Admin\GalleryController as AdminGalleryController;
use App\Http\Controllers\Admin\NotionPageController as AdminNotionPageController;
use App\Http\Controllers\Admin\NotionPageSearchController as AdminNotionPageSearchController;
use App\Http\Controllers\Admin\PartyController as AdminPartyController;
use App\Http\Controllers\Admin\TransferController as AdminTransferController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\FrameFavoriteController;
use App\Http\Controllers\FrameLinkController;
use App\Http\Controllers\FrameRequestController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PartyDashboardController;
use App\Http\Controllers\PartyMetadataController;
use App\Http\Controllers\PictureDownloadController;
use App\Http\Controllers\PictureFileController;
use App\Http\Controllers\PictureReprintController;
use App\Http\Controllers\PictureVisibilityController;
use App\Http\Controllers\PrintCancellationController;
use App\Http\Middleware\ResolvePartyHost;
use Illuminate\Support\Facades\Route;

/**
 * The callback provisions a user on first login, so the three of them carry a
 * ceiling. Keyed by address alone, unlike the party routes: staff logging in
 * do not share a venue's wifi.
 */
Route::middleware('throttle:10,1')->group(function (): void {
    Route::get('login', [OAuthController::class, 'redirect'])->name('login');
    Route::get('auth/{provider}/redirect', [OAuthController::class, 'redirect'])->name('auth.redirect');
    Route::get('auth/{provider}/callback', [OAuthController::class, 'callback'])->name('auth.callback');
});
Route::post('logout', [OAuthController::class, 'destroy'])->name('logout');

/**
 * Declared ahead of the `{party}` group, which would otherwise read
 * `transfers` as a party name and capture `/transfers/dashboard`.
 */
Route::get('transfers/{party}', [PartyController::class, 'show'])
    ->middleware(ResolvePartyHost::class)
    ->name('transfers.show');

/**
 * The client signs here. Declared ahead of the `{party}` group for the same
 * reason.
 */
Route::get('contrat/{contract:uuid}', [ContractController::class, 'show'])->name('contracts.show');

/**
 * The client picks their frame here. Declared ahead of the `{party}` group
 * for the same reason.
 */
Route::get('cadres/{frameLink:token}', [FrameLinkController::class, 'show'])->name('frame-links.show');
Route::middleware('throttle:frame-favorites')->group(function (): void {
    Route::put('cadres/{frameLink:token}/favoris/{frame}', [FrameFavoriteController::class, 'store'])->name('frame-links.favorites.store');
    Route::delete('cadres/{frameLink:token}/favoris/{frame}', [FrameFavoriteController::class, 'destroy'])->name('frame-links.favorites.destroy');
});
Route::post('cadres/{frameLink:token}/demandes', [FrameRequestController::class, 'store'])
    ->middleware('throttle:frame-requests')
    ->name('frame-links.requests.store');

Route::prefix('{party}')->name('party.')->group(function () {
    Route::get('/', [PartyController::class, 'show'])
        ->middleware(ResolvePartyHost::class)
        ->name('gallery');

    Route::post('download', PictureDownloadController::class)
        ->middleware('throttle:party-download')
        ->name('download');

    Route::post('metadata', PartyMetadataController::class)
        ->middleware(['party.host', 'throttle:party-metadata'])
        ->name('metadata.update');

    Route::get('pictures/{picture}', PictureFileController::class)
        ->scopeBindings()
        ->middleware('throttle:party-picture')
        ->name('pictures.show');

    Route::patch('pictures/{picture}/visibility', PictureVisibilityController::class)
        ->scopeBindings()
        ->middleware(['party.host', 'throttle:party-metadata'])
        ->name('pictures.visibility');

    Route::delete('pictures/{picture}/prints', PrintCancellationController::class)
        ->scopeBindings()
        ->middleware(['party.host', 'throttle:party-metadata'])
        ->name('pictures.prints.destroy');

    Route::post('prints', PictureReprintController::class)
        ->middleware(['party.host', 'throttle:party-metadata'])
        ->name('prints.store');

    Route::prefix('dashboard')->name('dashboard.')->middleware('auth')->group(function () {
        Route::get('/', [PartyDashboardController::class, 'show'])->name('show');

        Route::get('/pictures', [PartyDashboardController::class, 'pictures'])->name('pictures');
        Route::post('/pictures', [AdminGalleryController::class, 'store'])->name('pictures.store');
        Route::delete('/pictures', [AdminGalleryController::class, 'bulkDelete'])->name('pictures.bulk-delete');
    });
});

Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::post('parties/bulk', [AdminPartyController::class, 'bulkStore'])->name('parties.bulk-store');
    Route::get('parties/{party}/poster', [AdminPartyController::class, 'poster'])->name('parties.poster');
    Route::post('parties/{party}/host-token', [AdminPartyController::class, 'regenerateHostToken'])
        ->name('parties.host-token');
    Route::resource('parties', AdminPartyController::class)->except(['show', 'create', 'edit']);
    Route::get('notion/pages', AdminNotionPageSearchController::class)->name('notion.pages');
    Route::put('parties/{party}/notion-page', [AdminNotionPageController::class, 'party'])->name('parties.notion-page');
    Route::resource('transfers', AdminTransferController::class)->only(['index', 'store', 'destroy']);
    Route::get('contracts/{contract}/review', [AdminContractController::class, 'review'])->name('contracts.review');
    Route::post('contracts/{contract}/send', [AdminContractController::class, 'send'])->name('contracts.send');
    Route::put('contracts/{contract}/notion-page', [AdminNotionPageController::class, 'contract'])->name('contracts.notion-page');
    Route::resource('contracts', AdminContractController::class)->only(['index', 'store', 'destroy']);
    Route::post('frames/sync', [AdminFrameController::class, 'sync'])->name('frames.sync');
    Route::patch('frames', [AdminFrameController::class, 'bulkUpdate'])->name('frames.bulk-update');
    Route::get('frames/{frame}/pages', [AdminFrameController::class, 'pages'])->name('frames.pages');
    Route::post('frames/{frame}/publish', [AdminFrameController::class, 'publish'])->name('frames.publish');
    Route::post('frames/{frame}/ignore', [AdminFrameController::class, 'ignore'])->name('frames.ignore');
    Route::post('frames/{frame}/requeue', [AdminFrameController::class, 'requeue'])->name('frames.requeue');
    Route::post('frames/{frame}/duplicate', [AdminFrameController::class, 'duplicate'])->name('frames.duplicate');
    Route::resource('frames', AdminFrameController::class)->only(['index', 'update']);
    Route::put('frame-options/{kind}', [AdminFrameOptionController::class, 'update'])->name('frame-options.update');
    Route::put('frame-links/{frame_link}/notion-page', [AdminNotionPageController::class, 'frameLink'])->name('frame-links.notion-page');
    Route::resource('frame-links', AdminFrameLinkController::class)->only(['index', 'store', 'update']);
    Route::get('canva/connect', [AdminCanvaConnectionController::class, 'connect'])->name('canva.connect');
    Route::get('canva/callback', [AdminCanvaConnectionController::class, 'callback'])->name('canva.callback');
    Route::delete('canva/connection', [AdminCanvaConnectionController::class, 'destroy'])->name('canva.connection.destroy');
    Route::resource('connected-apps', AdminConnectedAppController::class)->only('destroy');
    Route::resource('users', AdminUserController::class)->only(['index', 'store', 'update', 'destroy']);
});
