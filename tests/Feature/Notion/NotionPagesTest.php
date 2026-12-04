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
    config()->set('services.notion.properties.options', 'Options');
    config()->set('services.notion.properties.offer', 'Photobooth');
    config()->set('services.notion.properties.prints', 'Nombre de tirages');
    config()->set('services.notion.properties.first_name', 'Prénom');
    config()->set('services.notion.properties.email', 'Mail');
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
        'client_name' => 'Mariage Domaine des Tilleuls',
        'client_email' => null,
    ]);
});

it('reads the client of a page: first name, then the title, which holds the last name', function () {
    $page = notionPagesWithResponses([notionRentalPage([
        'Name' => ['id' => 'title', 'type' => 'title', 'title' => [['type' => 'text', 'text' => ['content' => 'Lamy', 'link' => null], 'plain_text' => 'Lamy', 'href' => null, 'annotations' => ['bold' => false, 'italic' => false, 'strikethrough' => false, 'underline' => false, 'code' => false, 'color' => 'default']]]],
        'Prénom' => ['id' => 'f', 'type' => 'rich_text', 'rich_text' => [['type' => 'text', 'text' => ['content' => ' Sébastien ', 'link' => null], 'plain_text' => ' Sébastien ', 'href' => null, 'annotations' => ['bold' => false, 'italic' => false, 'strikethrough' => false, 'underline' => false, 'code' => false, 'color' => 'default']]]],
        'Mail' => ['id' => 'm', 'type' => 'email', 'email' => 'sebastien@example.com'],
    ])])->find('aaaaaaaa-0000-0000-0000-000000000001');

    expect($page->clientName)->toBe('Sébastien Lamy')
        ->and($page->clientEmail)->toBe('sebastien@example.com');
});

it('accepts a database id written without dashes', function () {
    config()->set('services.notion.database_id', '11111111222233334444555555555555');

    expect(notionPagesWithResponses([notionPagesFixture('page')])->find('x'))->toBeInstanceOf(NotionPage::class);
});

it('refuses a page from another database', function () {
    config()->set('services.notion.database_id', '99999999-2222-3333-4444-555555555555');

    notionPagesWithResponses([notionPagesFixture('page')])->find('aaaaaaaa-0000-0000-0000-000000000001');
})->throws(RuntimeException::class);

it('lists the upcoming open pages, soonest first', function () {
    $requests = [];
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-page-1')], $requests);

    $pages->search('', upcoming: true);

    $body = json_decode((string) $requests[1]['request']->getBody(), true);
    expect($body['filter'])->toBe(['and' => [
        ['property' => 'Date', 'date' => ['on_or_after' => now()->format('Y-m-d')]],
        ['property' => 'Status', 'status' => ['does_not_equal' => 'Sans suite']],
        ['property' => 'Status', 'status' => ['does_not_equal' => 'Plus disponible']],
        ['property' => 'Status', 'status' => ['does_not_equal' => 'Payé']],
        ['property' => 'Status', 'status' => ['does_not_equal' => 'Annulé']],
    ]])
        ->and($body['sorts'])->toBe([['property' => 'Date', 'direction' => 'ascending']]);
});

it('searches the upcoming open pages by title', function () {
    $requests = [];
    $pages = notionPagesWithResponses([notionPagesFixture('database'), notionPagesFixture('query-page-1')], $requests);

    $pages->search('Pinel', upcoming: true);

    $body = json_decode((string) $requests[1]['request']->getBody(), true);
    expect($body['filter']['and'])->toHaveCount(6)
        ->and($body['filter']['and'][5])->toBe(['property' => 'Name', 'rich_text' => ['contains' => 'Pinel']]);
});

/**
 * The page fixture, its properties replaced or completed by name.
 *
 * @param  array<string, mixed>  $properties
 */
function notionRentalPage(array $properties): Response
{
    $page = json_decode(file_get_contents(base_path('tests/Fixtures/notion/page.json')), true);
    $page['properties'] = [...$page['properties'], ...$properties];

    return new Response(200, ['Content-Type' => 'application/json'], json_encode($page));
}

/**
 * @return array{type: string, multi_select: list<array{id: string, name: string, color: string}>}
 */
function notionMultiSelect(string ...$names): array
{
    return ['type' => 'multi_select', 'multi_select' => array_map(fn (string $name): array => ['id' => md5($name), 'name' => $name, 'color' => 'default'], $names)];
}

it('reads the rental recap of a page', function () {
    $requests = [];
    $pages = notionPagesWithResponses([notionRentalPage([
        'Photobooth' => ['id' => 'p', 'type' => 'select', 'select' => ['id' => 'x', 'name' => 'Offre premium', 'color' => 'default']],
        'Options' => ['id' => 'o', ...notionMultiSelect('Pack de base', 'Impression', '300 tirages', 'Galerie en ligne', 'Livraison et montage sur place')],
        'Nombre de tirages' => ['id' => 'n', 'type' => 'formula', 'formula' => ['type' => 'number', 'number' => 300]],
    ])], $requests);

    expect($pages->rental('aaaaaaaa-0000-0000-0000-000000000001'))->toBe([
        'date' => '2026-09-12',
        'offer' => 'Offre premium',
        'printing' => true,
        'prints' => 300,
        'options' => ['Galerie en ligne', 'Livraison et montage sur place'],
    ])
        ->and($requests[0]['request']->getUri()->getPath())->toBe('/v1/pages/aaaaaaaa-0000-0000-0000-000000000001');
});

it('counts a print tier alone as printing', function () {
    $pages = notionPagesWithResponses([notionRentalPage(['Options' => ['id' => 'o', ...notionMultiSelect('200 tirages')]])]);

    expect($pages->rental('x'))->toMatchArray(['printing' => true, 'options' => []]);
});

it('leaves out of the rental recap what the page does not hold', function () {
    $pages = notionPagesWithResponses([notionRentalPage([
        'Date' => ['id' => 'date~', 'type' => 'date', 'date' => null],
        'Nombre de tirages' => ['id' => 'n', 'type' => 'formula', 'formula' => ['type' => 'number', 'number' => 0]],
    ])]);

    expect($pages->rental('x'))->toBe(['date' => null, 'offer' => null, 'printing' => false, 'prints' => null, 'options' => []]);
});

it('refuses the rental of a page from another database', function () {
    config()->set('services.notion.database_id', '99999999-2222-3333-4444-555555555555');

    notionPagesWithResponses([notionRentalPage([])])->rental('x');
})->throws(RuntimeException::class);
