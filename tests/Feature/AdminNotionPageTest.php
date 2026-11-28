<?php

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
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('search')->with('Pinel')->andReturn([pinelPage()]));

    $this->getJson(route('admin.notion.pages', ['search' => 'Pinel']))
        ->assertOk()
        ->assertExactJson([['id' => 'p1', 'title' => 'Mariage Pinel', 'url' => 'https://notion.so/p1', 'date' => '2026-10-10', 'status' => 'Livrée']]);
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
