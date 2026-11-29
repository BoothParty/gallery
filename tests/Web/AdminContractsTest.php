<?php

use App\Models\Contract;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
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
        ->assertSeeIn('table tbody tr:first-child', 'Copy link')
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

it('drafts a dropped PDF, lists it and opens its review', function () {
    Http::fake([
        '*/api/v2/envelope/create' => Http::response(['id' => 'envelope_abc']),
        '*/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]])),
    ]);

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

    $page->assertSeeIn('[data-contract-review]', 'Send for signature')
        ->assertSeeIn('[data-contract-fields]', 'Signature')
        ->assertSeeIn('table tbody tr:first-child', 'contrat-martin')
        ->assertSeeIn('table tbody tr:first-child', 'Draft')
        ->assertNoJavaScriptErrors();

    expect(Contract::query()->sole()->documenso_envelope_id)->toBe('envelope_abc');

    // A second PDF dropped over the open review is refused, not opened by the browser in place of the page.
    $accepted = $page->script(<<<'JS'
        () => {
            const files = new DataTransfer()
            files.items.add(new File(['%PDF-1.4'], 'autre.pdf', { type: 'application/pdf' }))
            return document.body.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: files }))
        }
    JS);

    expect($accepted)->toBeFalse()
        ->and(Contract::query()->count())->toBe(1);
    $page->assertSeeIn('[data-contract-review]', 'Send for signature');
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

    $page->assertSee('Documenso turned the request down (HTTP 400).')
        ->assertSee('No contracts yet.')
        ->assertNoJavaScriptErrors();
});

function fakeSendableDraft(): void
{
    Http::fake([
        '*/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [
            ['type' => 'NAME'],
            ['type' => 'TEXT', 'fieldMeta' => ['label' => 'Téléphone', 'required' => true]],
            ['type' => 'SIGNATURE', 'page' => 2],
        ]])),
        '*/api/v2/envelope/recipient/update-many' => Http::response(['data' => []]),
        '*/api/v2/envelope/distribute' => Http::response(['recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f']]]),
    ]);
}

it('sends a draft once the client is named', function () {
    fakeSendableDraft();
    Contract::factory()->create(['title' => 'contrat-martin', 'documenso_envelope_id' => 'envelope_abc']);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->click('Resume')
        ->assertSeeIn('[data-contract-fields]', 'Text · Téléphone')
        ->assertSeeIn('[data-contract-fields]', 'Page 2')
        ->assertButtonDisabled('Send to client')
        ->type('#signer-name', 'Camille Martin')
        ->type('#signer-email', 'camille@example.com')
        ->click('Send to client')
        ->assertMissing('[data-contract-review]')
        ->assertSeeIn('table tbody tr:first-child', 'Awaiting signature')
        ->assertSeeIn('table tbody tr:first-child', 'Camille Martin')
        ->assertNoJavaScriptErrors();
});

it('holds the send back while the client cannot sign', function () {
    Http::fake(['*/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']], 8 => [['type' => 'SIGNATURE']]]))]);
    Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->click('Resume')
        ->assertSeeIn('[data-contract-issues]', 'The PDF plans 2 signers')
        ->assertSee('Open in Documenso')
        ->type('#signer-name', 'Camille Martin')
        ->type('#signer-email', 'camille@example.com')
        ->assertButtonDisabled('Send to client')
        ->assertNoJavaScriptErrors();
});

it('offers no resume on a sent contract', function () {
    Contract::factory()->sent()->create();

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->assertSee('Delete')
        ->assertDontSee('Resume')
        ->assertNoJavaScriptErrors();
});

it('offers no action on a signed contract, whose only copy Documenso holds', function () {
    Contract::factory()->signed()->create();

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->assertSeeIn('table tbody tr:first-child', 'Signed')
        ->assertMissing('table tbody tr:first-child [aria-haspopup=menu]')
        ->assertNoJavaScriptErrors();
});

it('links the draft to its notion page from the review', function () {
    config()->set('services.notion.token', 'secret_test');
    fakeSendableDraft();
    $pinel = new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1');
    $this->mock(NotionPages::class, function ($mock) use ($pinel) {
        $mock->shouldReceive('search')->with('', true)->andReturn([$pinel]);
        $mock->shouldReceive('find')->with('p1')->andReturn($pinel);
    });
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->click('Resume')
        ->click('[data-contract-review] >> text=Link a Notion page…')
        ->click('Mariage Pinel')
        ->assertSeeIn('[data-contract-review]', 'Mariage Pinel')
        ->assertPresent('table tbody tr:first-child a[href="https://notion.so/p1"]')
        ->assertNoJavaScriptErrors();

    expect($contract->fresh()->notionLink->page_id)->toBe('p1');
});

it('shows in the review the notion page the draft came with', function () {
    config()->set('services.notion.token', 'secret_test');
    fakeSendableDraft();
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);
    $contract->linkNotionPage(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->click('Resume')
        ->assertSeeIn('[data-contract-review]', 'Mariage Pinel')
        ->assertNoJavaScriptErrors();
});

it('links a signed contract to its notion page', function () {
    config()->set('services.notion.token', 'secret_test');
    $pinel = new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1');
    $this->mock(NotionPages::class, function ($mock) use ($pinel) {
        $mock->shouldReceive('search')->with('', true)->andReturn([$pinel]);
        $mock->shouldReceive('find')->with('p1')->andReturn($pinel);
    });
    $contract = Contract::factory()->signed()->create(['title' => 'Contrat Pinel']);

    $page = browserPage(fn () => visit(route('admin.contracts.index')));

    $page->click('table tbody tr:first-child >> text=Link a Notion page')
        ->assertSeeIn('[data-slot=dialog-title]', 'Contrat Pinel')
        ->click('Mariage Pinel')
        ->click('Save')
        ->assertPresent('table tbody tr:first-child a[href="https://notion.so/p1"]')
        ->click('table tbody tr:first-child [aria-haspopup=menu]')
        ->assertSee('Change Notion page')
        ->assertDontSee('Delete')
        ->assertNoJavaScriptErrors();

    expect($contract->fresh()->notionLink->page_id)->toBe('p1');
});

it('reaches the contracts screen from the sidebar', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Contracts')
        ->assertSeeIn('main > div h1', 'Contracts')
        ->assertNoJavaScriptErrors();
});
