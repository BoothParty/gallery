<?php

it('opens the signing instructions until the client reads the contract', function () {
    $page = browserPage(fn () => visit(route('contract.demo')));

    $page->assertSee('Signer votre contrat en trois étapes')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'false')
        ->click('Lire le contrat')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'true')
        ->click('Revoir les instructions')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'false')
        ->assertNoJavaScriptErrors();
});

it('confirms the signature without the instructions', function () {
    $page = browserPage(fn () => visit(route('contract.demo.signed')));

    $page->assertSee("Merci, c'est signé")
        ->assertSeeIn('[data-contract-status]', 'Signé le 1 juin 2026')
        ->assertAttribute('[data-contract-help]', 'aria-hidden', 'true')
        ->assertNoJavaScriptErrors();
});
