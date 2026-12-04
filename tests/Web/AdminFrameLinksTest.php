<?php

use App\Enums\FrameOrientation;
use App\Models\FrameLink;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['name' => 'Admin']));
});

it('creates a link from the dialog', function () {
    $page = browserPage(fn () => visit(route('admin.frame-links.index')));

    $page->click('New link')
        ->fill('#create-frame-link-name', 'Camille Martin')
        ->fill('#create-frame-link-email', 'camille@example.com')
        ->click('Landscape')
        ->click('Create link')
        ->assertSee('camille@example.com')
        ->assertSee('Not opened yet')
        ->assertNoJavaScriptErrors();

    expect(FrameLink::sole()->only('client_name', 'orientation'))
        ->toBe(['client_name' => 'Camille Martin', 'orientation' => FrameOrientation::Landscape]);
});

it('opens a link on a click, with its address to copy, and updates it', function () {
    $link = FrameLink::factory()->create(['client_name' => 'Camille Martin', 'orientation' => FrameOrientation::Portrait]);

    $page = browserPage(fn () => visit(route('admin.frame-links.index')));

    $page->click('Camille Martin')
        ->assertValue('#edit-frame-link-name', 'Camille Martin')
        ->assertValue('[aria-label="Link to send"]', $link->publicUrl())
        ->fill('#edit-frame-link-name', 'Camille Durand')
        ->click('Update link')
        ->assertSee('Camille Durand')
        ->assertNoJavaScriptErrors();

    expect($link->fresh()->client_name)->toBe('Camille Durand');
});
