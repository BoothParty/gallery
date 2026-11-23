<?php

use App\Models\Contract;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists contracts with their signer and status', function () {
    Contract::factory()->sent()->create(['title' => 'Contrat Martin', 'signer_name' => 'Camille Martin']);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->assertSeeIn('table tbody tr:first-child', 'Contrat Martin')
        ->assertSeeIn('table tbody tr:first-child', 'Camille Martin')
        ->assertSeeIn('table tbody tr:first-child', 'Awaiting signature')
        ->assertNoJavaScriptErrors();
});

it('turns down a dropped file that is not a PDF', function () {
    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->assertSee('Drop a contract PDF here')
        ->script(<<<'JS'
            () => {
                const files = new DataTransfer()
                files.items.add(new File(['jpeg'], 'IMG_0001.jpg', { type: 'image/jpeg' }))
                document.body.dispatchEvent(new DragEvent('dragenter', { bubbles: true, cancelable: true, dataTransfer: files }))
                document.body.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: files }))
            }
        JS);

    $page->assertSee('The contract must be a PDF.')
        ->assertPresent('[data-dragging=false]')
        ->assertNoJavaScriptErrors();
});

it('drafts a dropped PDF and lists it', function () {
    Http::fake(['*/api/v2/envelope/create' => Http::response(['id' => 'envelope_abc'])]);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->assertSee('No contracts yet.')
        ->script(<<<'JS'
            () => {
                const files = new DataTransfer()
                files.items.add(new File(['%PDF-1.4'], 'contrat-martin.pdf', { type: 'application/pdf' }))
                document.body.dispatchEvent(new DragEvent('dragenter', { bubbles: true, cancelable: true, dataTransfer: files }))
                document.body.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: files }))
            }
        JS);

    $page->assertSeeIn('table tbody tr:first-child', 'contrat-martin')
        ->assertSeeIn('table tbody tr:first-child', 'Draft')
        ->assertSee('Drop a contract PDF here')
        ->assertNoJavaScriptErrors();

    expect(Contract::query()->sole()->documenso_envelope_id)->toBe('envelope_abc');
});

it('shows why Documenso turned a dropped PDF down', function () {
    Http::fake(['*/api/v2/envelope/create' => Http::response(['message' => 'Invalid PDF'], 400)]);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->assertSee('Drop a contract PDF here')
        ->script(<<<'JS'
            () => {
                const files = new DataTransfer()
                files.items.add(new File(['%PDF-1.4'], 'contrat-martin.pdf', { type: 'application/pdf' }))
                document.body.dispatchEvent(new DragEvent('dragenter', { bubbles: true, cancelable: true, dataTransfer: files }))
                document.body.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: files }))
            }
        JS);

    $page->assertSee('Documenso could not take this PDF. Try again in a moment.')
        ->assertSee('No contracts yet.')
        ->assertNoJavaScriptErrors();
});

it('reaches the contracts screen from the sidebar', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Contracts')
        ->assertSeeIn('main > div h1', 'Contracts')
        ->assertNoJavaScriptErrors();
});
