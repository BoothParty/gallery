<?php

use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Notion\Notion;

function notionPagesWithResponses(array $responses, array &$requests = []): NotionPages
{
    $handlerStack = HandlerStack::create(new MockHandler($responses));
    $handlerStack->push(Middleware::history($requests));

    return new NotionPages(Notion::createWithPsrImplementations(
        new GuzzleClient(['handler' => $handlerStack]),
        new HttpFactory,
        'secret_test',
    ));
}

function notionPagesFixture(string $name): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], file_get_contents(
        base_path("tests/Fixtures/notion/{$name}.json")
    ));
}

beforeEach(function () {
    config()->set('services.notion.database_id', '11111111-2222-3333-4444-555555555555');
    config()->set('services.notion.properties.name', 'Name');
    config()->set('services.notion.properties.date', 'Date');
    config()->set('services.notion.properties.status', 'Status');
});

it('searches the pages whose title contains the query', function () {
    $requests = [];
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-page-1')], $requests);

    $results = $pages->search('Pinel');

    $body = json_decode((string) $requests[1]['request']->getBody(), true);
    expect($body['filter'])->toBe(['property' => 'Name', 'rich_text' => ['contains' => 'Pinel']])
        ->and($body['sorts'])->toBe([['property' => 'Date', 'direction' => 'descending']])
        ->and($body['page_size'])->toBe(10)
        ->and($results[0])->toBeInstanceOf(NotionPage::class)
        ->and($results[0]->title)->toBe('Mariage Domaine des Tilleuls')
        ->and($results[0]->url)->toBe('https://www.notion.so/aaaaaaaa000000000000000000000001')
        ->and($results[0]->date->format('Y-m-d'))->toBe('2026-09-12')
        ->and($results[0]->status)->toBeNull();
});

it('searches on the title property of the database whatever the configured name', function () {
    config()->set('services.notion.properties.name', 'Nom');
    $requests = [];
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-page-1')], $requests);

    $pages->search('Pinel');

    $body = json_decode((string) $requests[1]['request']->getBody(), true);
    expect($body['filter']['property'])->toBe('Name');
});

it('lists the past pages first when the query is empty', function () {
    $requests = [];
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-page-1')], $requests);

    $pages->search('');

    $body = json_decode((string) $requests[1]['request']->getBody(), true);
    expect($body['filter'])->toBe(['property' => 'Date', 'date' => ['on_or_before' => now()->format('Y-m-d')]])
        ->and($body['sorts'])->toBe([['property' => 'Date', 'direction' => 'descending']])
        ->and($body['page_size'])->toBe(10);
});

it('falls back to Untitled for a page without title', function () {
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-untitled')]);

    expect($pages->search('x')[0]->title)->toBe('Untitled');
});

it('finds a page of the configured database', function () {
    $page = notionPagesWithResponses([notionPagesFixture('page')])->find('aaaaaaaa-0000-0000-0000-000000000001');

    expect($page->toArray())->toBe([
        'id' => 'aaaaaaaa-0000-0000-0000-000000000001',
        'title' => 'Mariage Domaine des Tilleuls',
        'url' => 'https://www.notion.so/aaaaaaaa000000000000000000000001',
        'date' => '2026-09-12',
        'status' => 'Confirmé',
    ]);
});

it('accepts a database id written without dashes', function () {
    config()->set('services.notion.database_id', '11111111222233334444555555555555');

    expect(notionPagesWithResponses([notionPagesFixture('page')])->find('x'))->toBeInstanceOf(NotionPage::class);
});

it('refuses a page from another database', function () {
    config()->set('services.notion.database_id', '99999999-2222-3333-4444-555555555555');

    notionPagesWithResponses([notionPagesFixture('page')])->find('aaaaaaaa-0000-0000-0000-000000000001');
})->throws(RuntimeException::class);
