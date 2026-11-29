<?php

namespace App\Services\PartySources;

use App\Models\Party;

interface PartySource
{
    /**
     * Stable identifier of the source, matching its key in config('party.sources').
     */
    public function key(): string;

    /**
     * Human readable name of the source, displayed in the admin.
     */
    public function label(): string;

    /**
     * Events the source knows about, upcoming ones included; filtering and
     * ordering are handled by the PartySourceManager.
     *
     * @return list<PartySourceEvent>
     */
    public function events(): array;

    /**
     * Record that the party was created from one of the source's events.
     *
     * @param  string  $eventId  Id of the event within the source, without its key prefix.
     */
    public function link(Party $party, string $eventId, string $name, ?string $url): void;

    /**
     * Name of the party already created from each of the given events, keyed
     * by event id; events no party was created from are left out.
     *
     * @param  list<string>  $eventIds  Ids within the source, without their key prefix.
     * @return array<string, string>
     */
    public function importedParties(array $eventIds): array;
}
