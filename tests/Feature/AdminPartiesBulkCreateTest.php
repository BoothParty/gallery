<?php

use App\Models\Party;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\PartySources\NotionPartySource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * Seed the provider cache with an event no source would ever return, so a
 * refreshed listing is told apart from a cached one.
 */
function cacheStaleSourceEvents(): void
{
    Cache::put('party-sources.upcoming-events', [[
        'id' => 'stale:1',
        'name' => 'Stale event',
        'starts_at' => null,
        'source_key' => 'stale',
        'source_label' => 'Stale',
    ]], now()->addMinutes(10));
}

/**
 * Enable the Notion source with its listing already cached, so neither the
 * page nor the bulk import ever reaches Notion.
 *
 * @param  list<array{id: string, name: string, url: string|null}>  $events
 */
function cacheBulkNotionEvents(array $events): void
{
    config()->set('party.sources', ['notion' => NotionPartySource::class]);

    Cache::put('party-sources.upcoming-events', collect($events)->map(fn (array $event): array => [
        ...$event,
        'starts_at' => null,
        'gallery_name' => null,
        'source_key' => 'notion',
        'source_label' => 'Notion',
    ])->all(), now()->addMinutes(10));
}

it('exposes the party domain and defers the upcoming source events', function () {
    $this->get('/admin/parties')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/parties/index')
            ->where('partyDomain', config('party.domain'))
            ->missing('upcomingSourceEvents')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('upcomingSourceEvents')
                ->has('upcomingSourceEvents.0', fn ($event) => $event
                    ->has('id')
                    ->has('name')
                    ->has('starts_at')
                    ->has('gallery_name')
                    ->has('url')
                    ->has('party_name')
                    ->has('already_imported')
                    ->where('source_key', 'stub')
                    ->where('source_label', 'Local stub')
                )
            )
            ->etc()
        );
});

it('carries the real party name of the events already imported', function () {
    cacheBulkNotionEvents([
        ['id' => 'notion:page-1', 'name' => 'Mariage Pinel', 'url' => null],
        ['id' => 'notion:page-2', 'name' => 'Soirée Teclib', 'url' => null],
    ]);
    Party::factory()->create(['name' => 'mariage-pinel'])
        ->linkNotionPage(new NotionPage('page-1', 'Mariage Pinel', 'https://www.notion.so/page1'));

    $this->get('/admin/parties')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('upcomingSourceEvents.0.id', 'notion:page-1')
                ->where('upcomingSourceEvents.0.party_name', 'mariage-pinel')
                ->where('upcomingSourceEvents.1.party_name', null)
            )
            ->etc()
        );
});

it('serves the cached source events by default', function () {
    cacheStaleSourceEvents();

    $this->get('/admin/parties')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('upcomingSourceEvents.0.id', 'stale:1')
            )
            ->etc()
        );
});

it('bypasses the cache when the refresh flag is set', function () {
    cacheStaleSourceEvents();

    $this->get('/admin/parties?refresh=1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('upcomingSourceEvents.0.source_key', 'stub')
            )
            ->etc()
        );
});

it('creates several parties at once from the selected events', function () {
    $this->post('/admin/parties/bulk', [
        'parties' => [
            ['name' => 'domaine-des-tilleuls', 'source_event_id' => 'stub:stub-domaine-des-tilleuls'],
            ['name' => 'chateau-de-la-motte', 'source_event_id' => 'stub:stub-chateau-de-la-motte'],
        ],
    ])->assertRedirect('/admin/parties');

    expect(Party::query()->orderBy('id')->pluck('name')->all())
        ->toBe(['domaine-des-tilleuls', 'chateau-de-la-motte']);
});

it('links each party created from a notion event to its page', function () {
    cacheBulkNotionEvents([['id' => 'notion:page-1', 'name' => 'Mariage Pinel', 'url' => 'https://www.notion.so/page1']]);

    $this->post('/admin/parties/bulk', [
        'parties' => [['name' => 'mariage-pinel', 'source_event_id' => 'notion:page-1']],
    ])->assertRedirect('/admin/parties');

    expect(Party::firstWhere('name', 'mariage-pinel')->notionLink->only('page_id', 'title', 'url'))
        ->toBe(['page_id' => 'page-1', 'title' => 'Mariage Pinel', 'url' => 'https://www.notion.so/page1']);
});

it('links the party with a rebuilt title and url when the event left the cache', function () {
    Log::spy();
    cacheBulkNotionEvents([]);

    $this->post('/admin/parties/bulk', [
        'parties' => [['name' => 'mariage-pinel', 'source_event_id' => 'notion:page-1']],
    ])->assertRedirect('/admin/parties');

    expect(Party::firstWhere('name', 'mariage-pinel')->notionLink->only('page_id', 'title', 'url'))
        ->toBe(['page_id' => 'page-1', 'title' => 'mariage-pinel', 'url' => 'https://www.notion.so/page1']);
    Log::shouldHaveReceived('warning')->with('Imported party left unlinked', Mockery::any())->once();
});

it('creates a party without any link when no event is provided', function () {
    $this->post('/admin/parties/bulk', [
        'parties' => [['name' => 'manual-party']],
    ])->assertRedirect('/admin/parties');

    expect(Party::firstWhere('name', 'manual-party')->notionLink)->toBeNull();
});

it('requires at least one selected event', function () {
    $this->post('/admin/parties/bulk', ['parties' => []])
        ->assertSessionHasErrors('parties');

    expect(Party::query()->count())->toBe(0);
});

it('rejects a party name submitted twice', function () {
    $this->post('/admin/parties/bulk', [
        'parties' => [
            ['name' => 'same-name'],
            ['name' => 'same-name'],
        ],
    ])->assertSessionHasErrors('parties.1.name');

    expect(Party::query()->count())->toBe(0);
});

it('rejects a party name already taken and creates nothing', function () {
    Party::factory()->create(['name' => 'already-taken']);

    $this->post('/admin/parties/bulk', [
        'parties' => [
            ['name' => 'brand-new'],
            ['name' => 'already-taken'],
        ],
    ])->assertSessionHasErrors('parties.1.name');

    expect(Party::query()->where('name', 'brand-new')->exists())->toBeFalse();
});

it('requires a name for every selected event', function () {
    $this->post('/admin/parties/bulk', [
        'parties' => [
            ['name' => ''],
        ],
    ])->assertSessionHasErrors('parties.0.name');

    expect(Party::query()->count())->toBe(0);
});
