<?php

namespace App\Mcp\Tools;

use App\Services\PartySources\PartySourceManager;
use Illuminate\Support\Str;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-week-rentals')]
#[Description('Lists the confirmed rentals still to come this week that include an online gallery, read from Notion, and the party already created for each. An empty list may also mean that Notion could not be reached.')]
#[IsReadOnly]
class ListWeekRentalsTool extends Tool
{
    public function handle(PartySourceManager $partySourceManager): ResponseFactory
    {
        return Response::structured([
            'rentals' => collect($partySourceManager->upcomingEvents(fresh: true))
                ->map(fn (array $event): array => [
                    'id' => $event['id'],
                    'title' => $event['name'],
                    'date' => $event['starts_at'],
                    'party_name' => $event['party_name'],
                    'suggested_name' => $this->suggestedName($event['gallery_name'] ?? $event['name']),
                ])
                ->all(),
        ]);
    }

    /**
     * The team fills the gallery name by hand in Notion, so even that one may
     * not be a valid subdomain yet.
     */
    private function suggestedName(string $name): string
    {
        return rtrim(Str::limit(Str::slug($name), 63, ''), '-');
    }
}
