<?php

namespace App\Services\PartySources;

use App\Models\Party;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class PartySourceManager
{
    private const CACHE_KEY = 'party-sources.upcoming-events';

    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * Upcoming events of every enabled source, oldest first; undated events come
     * last. Shaped for the admin parties page.
     *
     * The providers are cached, but whether an event was already imported is
     * resolved on every call so a freshly created party shows up right away.
     *
     * @return list<array<string, string|bool|null>>
     */
    public function upcomingEvents(bool $fresh = false): array
    {
        if ($fresh) {
            $this->forget();
        }

        $events = Cache::remember(
            self::CACHE_KEY,
            now()->addSeconds((int) config('party.cache_ttl')),
            fn (): array => $this->collectEvents(),
        );

        return $this->markImportedEvents($events);
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Tie a freshly created party to the event it came from, read from the
     * cached listing the admin picked it in, so nothing goes over the network
     * while the import transaction is open. An event gone from the cache in
     * the meantime still links the party, titled after it, rather than failing
     * the import.
     *
     * @param  string  $sourceEventId  The event id prefixed with its source key, as listed by upcomingEvents().
     */
    public function linkImportedParty(Party $party, string $sourceEventId): void
    {
        $event = collect(Cache::get(self::CACHE_KEY, []))->firstWhere('id', $sourceEventId);
        $source = collect($this->sources())
            ->first(fn (PartySource $source): bool => $source->key() === Str::before($sourceEventId, ':'));

        if ($event === null || $source === null) {
            Log::warning('Imported party left unlinked', [
                'party' => $party->name,
                'source_event_id' => $sourceEventId,
            ]);
        }

        if ($source === null) {
            return;
        }

        $source->link($party, Str::after($sourceEventId, ':'), $event['name'] ?? $party->name, $event['url'] ?? null);
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function collectEvents(): array
    {
        return collect($this->sources())
            ->flatMap(fn (PartySource $source): array => $this->eventsOf($source))
            ->sortBy(fn (array $event): string => $event['starts_at'] ?? '9999')
            ->values()
            ->all();
    }

    /**
     * The upcoming events of one source, or none of them when it cannot be
     * reached.
     *
     * A remote source is allowed to be down: it feeds a suggestion list on the
     * admin parties page, so degrading to an empty list keeps the page usable
     * where letting the failure through would take the whole page down with it.
     *
     * @return list<array<string, string|null>>
     */
    private function eventsOf(PartySource $source): array
    {
        try {
            return collect($source->events())
                ->reject(fn (PartySourceEvent $event): bool => $event->startsAt !== null && $event->startsAt->isPast())
                ->map(fn (PartySourceEvent $event): array => $event->toArray($source))
                ->all();
        } catch (Throwable $exception) {
            Log::error('Party source unreachable', [
                'source' => $source->key(),
                'exception' => $exception,
            ]);

            return [];
        }
    }

    /**
     * Events already turned into a party carry that party's own name, so the
     * admin reads the address the gallery really lives at rather than the name
     * the dialog would have suggested.
     *
     * @param  list<array<string, string|null>>  $events
     * @return list<array<string, string|bool|null>>
     */
    private function markImportedEvents(array $events): array
    {
        $eventIdsBySource = collect($events)->groupBy('source_key');
        $importedNames = collect();

        foreach ($this->sources() as $source) {
            $eventIds = $eventIdsBySource->get($source->key(), collect())
                ->map(fn (array $event): string => Str::after($event['id'], ':'))
                ->all();

            foreach ($source->importedParties($eventIds) as $eventId => $partyName) {
                $importedNames->put($source->key().':'.$eventId, $partyName);
            }
        }

        return collect($events)
            ->map(fn (array $event): array => [
                ...$event,
                'party_name' => $importedNames->get($event['id']),
                'already_imported' => $importedNames->has($event['id']),
            ])
            ->all();
    }

    /**
     * @return list<PartySource>
     */
    public function sources(): array
    {
        $sourceClasses = config('party.sources');

        if (! is_array($sourceClasses)) {
            return [];
        }

        return collect($sourceClasses)
            ->map(function (mixed $sourceClass, string $key): PartySource {
                if (! is_string($sourceClass) || ! is_subclass_of($sourceClass, PartySource::class)) {
                    throw new InvalidArgumentException(
                        "The [{$key}] party source must implement ".PartySource::class.'.'
                    );
                }

                return $this->container->make($sourceClass);
            })
            ->values()
            ->all();
    }
}
