<?php

it('renders the contract awaiting signature', function () {
    $this->get(route('contract.demo'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('party/contract')
            ->where('contract.signed_at', null)
            ->has('contract.recap', 2)
        );
});

it('renders the signed contract', function () {
    $this->get(route('contract.demo.signed'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('party/contract')
            ->whereNot('contract.signed_at', null)
        );
});
