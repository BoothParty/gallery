<?php

use App\Enums\FrameOrientation;
use App\Models\FrameLink;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;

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

it('fills the empty client fields from the picked notion page, keeping what was typed', function () {
    config()->set('services.notion.token', 'secret_test');
    $lamy = new NotionPage('p1', 'Lamy', 'https://notion.so/p1', clientName: 'Sébastien Lamy', clientEmail: 'sebastien@example.com');
    $this->mock(NotionPages::class, function ($mock) use ($lamy) {
        $mock->shouldReceive('search')->andReturn([$lamy]);
        $mock->shouldReceive('find')->with('p1')->andReturn($lamy);
    });

    $page = browserPage(fn () => visit(route('admin.frame-links.index')));

    $page->click('New link')
        ->fill('#create-frame-link-name', 'Seb Lamy')
        ->click('Link a Notion page…')
        ->type('input[placeholder^="Client"]', 'Lamy')
        ->click('button >> text=Lamy')
        ->assertValue('#create-frame-link-name', 'Seb Lamy')
        ->assertValue('#create-frame-link-email', 'sebastien@example.com')
        ->click('Create link')
        ->assertSee('sebastien@example.com')
        ->assertNoJavaScriptErrors();

    expect(FrameLink::sole()->client_name)->toBe('Seb Lamy')
        ->and(FrameLink::sole()->notionLink->page_id)->toBe('p1');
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
