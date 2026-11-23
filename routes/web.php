<?php

use App\Http\Controllers\Admin\ContractController as AdminContractController;
use App\Http\Controllers\Admin\GalleryController as AdminGalleryController;
use App\Http\Controllers\Admin\PartyController as AdminPartyController;
use App\Http\Controllers\Admin\TransferController as AdminTransferController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\OAuthController;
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
 * Mockup of the rental contract signature, on fixed data until contracts
 * exist. Declared ahead of the `{party}` group for the same reason.
 */
$demoContract = [
    'event_line' => 'Camille & Antoine · 12 juin 2026 · Domaine des Oliviers',
    'booth' => ['name' => 'Borne Miroir', 'description' => 'Miroir pleine hauteur animé, pour les réceptions.'],
    'recap' => [
        ['label' => 'Formule', 'value' => 'Avec impression', 'detail' => '400 tirages 10 × 15 inclus'],
        ['label' => 'Options', 'value' => "Galerie en ligne · Livre d'or audio", 'detail' => null],
    ],
    'signed_at' => null,
    'download_url' => null,
    'signing_url' => null,
];

Route::inertia('contrat', 'party/contract', ['contract' => $demoContract])->name('contract.demo');
Route::inertia('contrat/signe', 'party/contract', [
    'contract' => [...$demoContract, 'signed_at' => '2026-06-01T10:00:00+02:00'],
])->name('contract.demo.signed');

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
    Route::resource('transfers', AdminTransferController::class)->only(['index', 'store', 'destroy']);
    Route::get('contracts/{contract}/review', [AdminContractController::class, 'review'])->name('contracts.review');
    Route::post('contracts/{contract}/send', [AdminContractController::class, 'send'])->name('contracts.send');
    Route::resource('contracts', AdminContractController::class)->only(['index', 'store', 'destroy']);
    Route::resource('users', AdminUserController::class)->only(['index', 'store', 'update', 'destroy']);
});
