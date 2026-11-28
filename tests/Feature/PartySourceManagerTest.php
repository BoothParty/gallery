<?php

use App\Models\Party;
use App\Services\Notion\NotionPage;
use App\Services\PartySources\NotionPartySource;
use App\Services\PartySources\PartySource;
use App\Services\PartySources\PartySourceEvent;
use App\Services\PartySources\PartySourceManager;
use App\Services\PartySources\StubPartySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

it('resolves the sources enabled in the configuration', function () {
    $sources = app(PartySourceManager::class)->sources();

    expect($sources)->toHaveCount(1);
    expect($sources[0])->toBeInstanceOf(StubPartySource::class);
});

it('rejects a source that does not implement the contract', function () {
    config()->set('party.sources', ['broken' => stdClass::class]);

    expect(fn () => app(PartySourceManager::class)->sources())
        ->toThrow(InvalidArgumentException::class, 'The [broken] party source must implement');
});

it('drops past events and orders the upcoming ones by date', function () {
    config()->set('party.sources', ['fake' => FakePartySource::class]);

    $events = app(PartySourceManager::class)->upcomingEvents();

    expect(collect($events)->pluck('name')->all())->toBe(['Soon', 'Later', 'Undated']);
    expect($events[0]['id'])->toBe('fake:soon');
    expect($events[0]['source_label'])->toBe('Fake');
    expect($events[2]['starts_at'])->toBeNull();
});

it('degrades to the reachable sources when one is down', function () {
    config()->set('party.sources', ['broken' => BrokenPartySource::class, 'fake' => FakePartySource::class]);

    $events = app(PartySourceManager::class)->upcomingEvents();

    expect(collect($events)->pluck('name')->all())->toBe(['Soon', 'Later', 'Undated']);
});

it('exposes the stub events to the administration', function () {
    $events = app(PartySourceManager::class)->upcomingEvents();

    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        expect($event['source_key'])->toBe('stub');
        expect($event['name'])->toBeString()->not->toBeEmpty();
    }
});

it('queries the sources once and serves the cache afterwards', function () {
    config()->set('party.sources', ['counting' => CountingPartySource::class]);
    CountingPartySource::$calls = 0;

    $manager = app(PartySourceManager::class);

    $manager->upcomingEvents();
    $manager->upcomingEvents();

    expect(CountingPartySource::$calls)->toBe(1);
});

it('queries the sources again when asked for fresh events', function () {
    config()->set('party.sources', ['counting' => CountingPartySource::class]);
    CountingPartySource::$calls = 0;

    $manager = app(PartySourceManager::class);

    $manager->upcomingEvents();
    $manager->upcomingEvents(fresh: true);

    expect(CountingPartySource::$calls)->toBe(2);
});

/**
 * Enable the Notion source with two events already cached, so the manager
 * never reaches Notion.
 */
function cacheManagerNotionEvents(): void
{
    config()->set('party.sources', ['notion' => NotionPartySource::class]);

    Cache::put('party-sources.upcoming-events', collect(['page-1' => 'Mariage Pinel', 'page-2' => 'Soirée Teclib'])
        ->map(fn (string $name, string $pageId): array => [
            'id' => 'notion:'.$pageId,
            'name' => $name,
            'starts_at' => null,
            'gallery_name' => null,
            'url' => null,
            'source_key' => 'notion',
            'source_label' => 'Notion',
        ])->values()->all(), now()->addMinutes(10));
}

function managerNotionPage(): NotionPage
{
    return new NotionPage('page-1', 'Mariage Pinel', 'https://www.notion.so/page1');
}

it('flags the events already imported as a party', function () {
    cacheManagerNotionEvents();
    Party::factory()->create(['name' => 'mariage-pinel'])->linkNotionPage(managerNotionPage());

    $events = collect(app(PartySourceManager::class)->upcomingEvents())->keyBy('id');

    expect($events['notion:page-1']['already_imported'])->toBeTrue()
        ->and($events['notion:page-1']['party_name'])->toBe('mariage-pinel')
        ->and($events['notion:page-2']['already_imported'])->toBeFalse()
        ->and($events['notion:page-2']['party_name'])->toBeNull();
});

it('ignores the transfers linked to an event page', function () {
    cacheManagerNotionEvents();
    Party::factory()->transfer()->create()->linkNotionPage(managerNotionPage());

    $events = collect(app(PartySourceManager::class)->upcomingEvents())->keyBy('id');

    expect($events['notion:page-1']['already_imported'])->toBeFalse();
});

it('flags a freshly imported event even though the events are cached', function () {
    cacheManagerNotionEvents();
    $manager = app(PartySourceManager::class);

    $manager->upcomingEvents();
    Party::factory()->create()->linkNotionPage(managerNotionPage());

    $events = collect($manager->upcomingEvents())->keyBy('id');

    expect($events['notion:page-1']['already_imported'])->toBeTrue();
});

class FakePartySource implements PartySource
{
    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake';
    }

    public function events(): array
    {
        return [
            new PartySourceEvent(id: 'undated', name: 'Undated'),
            new PartySourceEvent(id: 'later', name: 'Later', startsAt: CarbonImmutable::now()->addMonth()),
            new PartySourceEvent(id: 'past', name: 'Past', startsAt: CarbonImmutable::now()->subDay()),
            new PartySourceEvent(id: 'soon', name: 'Soon', startsAt: CarbonImmutable::now()->addDay()),
        ];
    }

    public function link(Party $party, string $eventId, string $name, ?string $url): void
    {
        //
    }

    public function importedParties(array $eventIds): array
    {
        return [];
    }
}

class BrokenPartySource implements PartySource
{
    public function key(): string
    {
        return 'broken';
    }

    public function label(): string
    {
        return 'Broken';
    }

    public function events(): array
    {
        throw new RuntimeException('the source is down');
    }

    public function link(Party $party, string $eventId, string $name, ?string $url): void
    {
        //
    }

    public function importedParties(array $eventIds): array
    {
        return [];
    }
}

class CountingPartySource implements PartySource
{
    public static int $calls = 0;

    public function key(): string
    {
        return 'counting';
    }

    public function label(): string
    {
        return 'Counting';
    }

    public function events(): array
    {
        self::$calls++;

        return [
            new PartySourceEvent(id: 'only', name: 'Only', startsAt: CarbonImmutable::now()->addWeek()),
        ];
    }

    public function link(Party $party, string $eventId, string $name, ?string $url): void
    {
        //
    }

    public function importedParties(array $eventIds): array
    {
        return [];
    }
}
