<?php

use App\Models\Contract;
use App\Models\Party;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
use Carbon\CarbonImmutable;

beforeEach(function () {
    config()->set('services.notion.token', 'secret_test');
    $this->actingAs(User::factory()->create());
});

function pinelPage(): NotionPage
{
    return new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1', CarbonImmutable::parse('2026-10-10'), 'Livrée');
}

it('searches the notion pages as json', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('search')->with('Pinel', false)->andReturn([pinelPage()]));

    $this->getJson(route('admin.notion.pages', ['search' => 'Pinel']))
        ->assertOk()
        ->assertExactJson([['id' => 'p1', 'title' => 'Mariage Pinel', 'url' => 'https://notion.so/p1', 'date' => '2026-10-10', 'status' => 'Livrée', 'client_name' => null, 'client_email' => null]]);
});

it('searches the upcoming notion pages only when asked', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('search')->with('', true)->andReturn([pinelPage()]));

    $this->getJson(route('admin.notion.pages', ['upcoming' => 1]))->assertOk()->assertJsonCount(1);
});

it('answers 503 when notion is unreachable', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('search')->andThrow(new RuntimeException('down')));

    $this->getJson(route('admin.notion.pages'))
        ->assertStatus(503)
        ->assertJson(['message' => 'Notion is unreachable']);
});

it('hides the notion routes without a token', function () {
    config()->set('services.notion.token', null);
    $transfer = Party::factory()->transfer()->create();

    $this->getJson(route('admin.notion.pages'))->assertNotFound();
    $this->put(route('admin.parties.notion-page', $transfer), ['page_id' => null])->assertNotFound();
    $this->put(route('admin.contracts.notion-page', Contract::factory()->create()), ['page_id' => null])->assertNotFound();
});

it('links a transfer to the page found in notion', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(pinelPage()));
    $transfer = Party::factory()->transfer()->create();

    $this->from(route('admin.transfers.index'))
        ->put(route('admin.parties.notion-page', $transfer), ['page_id' => 'p1'])
        ->assertRedirect(route('admin.transfers.index'));

    expect($transfer->fresh()->notionLink->title)->toBe('Mariage Pinel');
});

it('unlinks a transfer', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(pinelPage());

    $this->put(route('admin.parties.notion-page', $transfer), ['page_id' => null])->assertRedirect();

    expect($transfer->fresh()->notionLink)->toBeNull();
});

it('keeps the current link when the page cannot be found', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->andThrow(new RuntimeException('down')));
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(new NotionPage('old', 'Ancienne', 'https://notion.so/old'));

    $this->put(route('admin.parties.notion-page', $transfer), ['page_id' => 'p1'])
        ->assertSessionHasErrors(['page_id' => 'This Notion page could not be found.']);

    expect($transfer->fresh()->notionLink->page_id)->toBe('old');
});

it('links a regular party as well', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(pinelPage()));
    $party = Party::factory()->create();

    $this->from(route('admin.parties.index'))
        ->put(route('admin.parties.notion-page', $party), ['page_id' => 'p1'])
        ->assertRedirect(route('admin.parties.index'));

    expect($party->fresh()->notionLink->page_id)->toBe('p1');
});

it('exposes the notion link of each party row', function () {
    $party = Party::factory()->create(['display_name' => 'Mariage Lemoine']);
    $party->linkNotionPage(pinelPage());

    $this->get(route('admin.parties.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.notion_link.title', 'Mariage Lemoine')
            ->where('rows.0.notion_link.description', 'Link the party “Mariage Lemoine” to its page in the Notion rentals database.')
            ->where('rows.0.notion_link.page.title', 'Mariage Pinel')
            ->where('notion_enabled', true)
        );
});

it('creates a party linked to the chosen notion page', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(pinelPage()));

    $this->post(route('admin.parties.store'), ['name' => 'mariage-pinel', 'notion_page_id' => 'p1'])
        ->assertRedirect(route('admin.parties.index'));

    expect(Party::sole()->notionLink->page_id)->toBe('p1');
});

it('creates no party when the chosen notion page cannot be found', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->andThrow(new RuntimeException('gone')));

    $this->post(route('admin.parties.store'), ['name' => 'mariage-pinel', 'notion_page_id' => 'p1'])
        ->assertSessionHasErrors(['notion_page_id' => 'This Notion page could not be found.']);

    expect(Party::count())->toBe(0);
});

it('exposes the notion link of each transfer row', function () {
    $transfer = Party::factory()->transfer()->create(['display_name' => 'Pinel']);
    $transfer->linkNotionPage(pinelPage());

    $this->get(route('admin.transfers.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.notion_link.title', 'Pinel')
            ->where('rows.0.notion_link.description', 'Link the transfer “Pinel” to its page in the Notion rentals database.')
            ->where('rows.0.notion_link.page.title', 'Mariage Pinel')
            ->where('notion_enabled', true)
        );
});

it('creates a transfer linked to the chosen notion page', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(pinelPage()));

    $this->postJson(route('admin.transfers.store'), ['display_name' => 'Pinel', 'notion_page_id' => 'p1'])
        ->assertCreated();

    expect(Party::sole()->notionLink->only('page_id', 'title'))->toBe(['page_id' => 'p1', 'title' => 'Mariage Pinel']);
});

it('creates nothing when the chosen notion page cannot be found', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->andThrow(new RuntimeException('gone')));

    $this->postJson(route('admin.transfers.store'), ['display_name' => 'Pinel', 'notion_page_id' => 'p1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['notion_page_id' => 'This Notion page could not be found.']);

    expect(Party::count())->toBe(0);
});

it('creates the transfer unlinked without a notion token', function () {
    config()->set('services.notion.token', null);
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldNotReceive('find'));

    $this->postJson(route('admin.transfers.store'), ['display_name' => 'Pinel', 'notion_page_id' => 'p1'])
        ->assertCreated();

    expect(Party::sole()->notionLink)->toBeNull();
});

it('links a contract to the page found in notion, signed or not', function () {
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(pinelPage()));
    $contract = Contract::factory()->signed()->create();

    $this->from(route('admin.contracts.index'))
        ->put(route('admin.contracts.notion-page', $contract), ['page_id' => 'p1'])
        ->assertRedirect(route('admin.contracts.index'));

    expect($contract->fresh()->notionLink->page_id)->toBe('p1');
});

it('unlinks a contract', function () {
    $contract = Contract::factory()->create();
    $contract->linkNotionPage(pinelPage());

    $this->put(route('admin.contracts.notion-page', $contract), ['page_id' => null])->assertRedirect();

    expect($contract->fresh()->notionLink)->toBeNull();
});

it('exposes the notion link of each contract row', function () {
    $contract = Contract::factory()->create(['title' => 'Contrat Pinel']);
    $contract->linkNotionPage(pinelPage());

    $this->get(route('admin.contracts.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.notion_link.title', 'Contrat Pinel')
            ->where('rows.0.notion_link.description', 'Link the contract “Contrat Pinel” to its page in the Notion rentals database.')
            ->where('rows.0.notion_link.page.title', 'Mariage Pinel')
            ->where('notion_enabled', true)
        );
});

it('drops the notion link of a deleted contract', function () {
    $contract = Contract::factory()->create();
    $contract->linkNotionPage(pinelPage());

    $contract->delete();

    $this->assertDatabaseMissing('notion_links', ['notionable_id' => $contract->id, 'notionable_type' => $contract->getMorphClass()]);
});
