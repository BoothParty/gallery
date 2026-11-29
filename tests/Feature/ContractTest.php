<?php

use App\Enums\ContractStatus;
use App\Models\Contract;

beforeEach(fn () => config(['services.documenso.url' => 'https://sign.example.test']));

it('frames the Documenso signing screen for the client', function () {
    $contract = Contract::factory()->sent()->create(['title' => 'Contrat Martin']);

    $this->get(route('contracts.show', $contract->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('party/contract')
            ->where('contract.title', 'Contrat Martin')
            ->where('contract.signed_at', null)
            ->where('contract.signing_url', "https://sign.example.test/embed/sign/{$contract->signing_token}")
            ->etc()
        );
});

it('confirms a signed contract without the signing screen', function () {
    $contract = Contract::factory()->signed()->create();

    $this->get(route('contracts.show', $contract->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('contract.signed_at', $contract->signed_at->toIso8601String())
            ->where('contract.signing_url', null)
        );
});

it('hides contracts that are not the client\'s to sign', function (ContractStatus $status) {
    $contract = Contract::factory()->sent()->create(['status' => $status]);

    $this->get(route('contracts.show', $contract->uuid))->assertNotFound();
})->with([ContractStatus::Draft, ContractStatus::Rejected]);

it('is reached through the uuid only', function () {
    $contract = Contract::factory()->sent()->create();

    $this->get("/contrat/{$contract->id}")->assertNotFound();
});

it('gives the client page the rental recap', function () {
    $rental = ['date' => '2027-06-12', 'offer' => 'Offre premium', 'printing' => true, 'prints' => 300, 'options' => ['Galerie en ligne']];
    $linked = Contract::factory()->sent()->create(['rental' => $rental]);
    $unlinked = Contract::factory()->sent()->create();

    $this->get(route('contracts.show', $linked->uuid))
        ->assertInertia(fn ($page) => $page->where('contract.rental', $rental)->etc());

    $this->get(route('contracts.show', $unlinked->uuid))
        ->assertInertia(fn ($page) => $page->where('contract.rental', null)->etc());
});
