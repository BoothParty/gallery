<?php

use App\Models\NotionLink;
use App\Models\Party;
use App\Services\Notion\NotionPage;

function notionPage(string $id = 'page-1'): NotionPage
{
    return new NotionPage($id, 'Mariage Pinel', 'https://www.notion.so/'.$id);
}

it('links a model to a notion page', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(new NotionPage('page-1', 'Mariage Pinel', 'https://www.notion.so/page1'));

    expect($transfer->notionLink->only('page_id', 'title', 'url'))
        ->toBe(['page_id' => 'page-1', 'title' => 'Mariage Pinel', 'url' => 'https://www.notion.so/page1']);
});

it('replaces the previous page instead of adding a second link', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(notionPage('page-1'));
    $transfer->linkNotionPage(notionPage('page-2'));

    expect(NotionLink::count())->toBe(1)
        ->and(NotionLink::first()->page_id)->toBe('page-2');
});

it('unlinks the page', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(notionPage());
    $transfer->unlinkNotionPage();

    expect($transfer->fresh()->notionLink)->toBeNull()
        ->and(NotionLink::count())->toBe(0);
});

it('lets two models share the same page', function () {
    Party::factory()->transfer()->count(2)->create()
        ->each(fn (Party $transfer) => $transfer->linkNotionPage(notionPage()));

    expect(NotionLink::where('page_id', 'page-1')->count())->toBe(2);
});

it('drops the link when the model is deleted', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(notionPage());
    $transfer->delete();

    expect(NotionLink::count())->toBe(0);
});

it('truncates a title longer than 255 characters', function () {
    $transfer = Party::factory()->transfer()->create();
    $transfer->linkNotionPage(new NotionPage('page-1', str_repeat('a', 300), 'https://www.notion.so/page1'));

    expect($transfer->fresh()->notionLink->title)->toHaveLength(255);
});

it('describes the notion link of a party according to its kind', function () {
    $transfer = Party::factory()->transfer()->create(['display_name' => 'Pinel']);
    $party = Party::factory()->create(['display_name' => 'Mariage Lemoine']);

    expect($transfer->notionLinkData())->toBe([
        'title' => 'Pinel',
        'description' => 'Link the transfer “Pinel” to its page in the Notion rentals database.',
        'page' => null,
    ])->and($party->notionLinkData()['description'])
        ->toBe('Link the party “Mariage Lemoine” to its page in the Notion rentals database.');
});
