<?php

use App\Models\Contract;

/** Nothing answers there: the frame stays blank, without leaving the test. */
beforeEach(fn () => config(['services.documenso.url' => 'http://127.0.0.1:9']));

it('opens the signing instructions above the Documenso frame', function () {
    $contract = Contract::factory()->sent()->create(['title' => 'Contrat Martin']);

    $page = browserPage(fn () => visit(route('contracts.show', $contract->uuid)));

    $page->assertSee('Signer votre contrat en trois étapes')
        ->assertSee('Contrat Martin')
        ->assertAttribute('[data-contract-signature] iframe', 'src', "http://127.0.0.1:9/embed/sign/{$contract->signing_token}")
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'false')
        ->click('Lire le contrat')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'true')
        ->click('Revoir les instructions')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'false')
        ->assertNoJavaScriptErrors();
});

it('confirms the signature without the instructions', function () {
    $contract = Contract::factory()->signed()->create(['signed_at' => '2026-06-01 10:00:00']);

    $page = browserPage(fn () => visit(route('contracts.show', $contract->uuid)));

    $page->assertSee("Merci, c'est signé")
        ->assertSeeIn('[data-contract-status]', 'Signé le 1 juin 2026')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'true')
        ->assertMissing('[data-contract-signature]')
        ->assertNoJavaScriptErrors();
});

it('confirms the signature as soon as the embed reports it', function () {
    $contract = Contract::factory()->sent()->create();

    $page = browserPage(fn () => visit(route('contracts.show', $contract->uuid)));

    $page->assertSee('En attente de votre signature')
        ->click('Lire le contrat')
        // A page of another origin cannot speak for Documenso.
        ->script("window.dispatchEvent(new MessageEvent('message', { origin: 'http://elsewhere.test', data: { action: 'document-completed' } }))");

    $page->assertSee('En attente de votre signature')
        ->script("window.dispatchEvent(new MessageEvent('message', { origin: 'http://127.0.0.1:9', data: { action: 'document-completed' } }))");

    $page->assertSee("Merci, c'est signé")
        ->assertMissing('[data-contract-signature]')
        ->assertNoJavaScriptErrors();
});

