<?php

namespace App\Services;

use App\Enums\PartyKind;
use App\Models\Party;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class AdminDashboardDataService
{
    /**
     * How many live parties the sidebar lists before the search box takes over.
     */
    private const SIDEBAR_PARTIES = 10;

    public function __construct(private ConnectedApps $connectedApps) {}

    /**
     * The sidebar's party list, its search index, and which party the page
     * lands on. Both lists come from one pass over the table, ordered by name
     * so the default party is a stable choice rather than whichever row the
     * database happened to return first. The connected apps go in the account
     * menu, and are left out of the partial reloads that do not ask for them.
     */
    public function sidebarData(?int $currentPartyId = null): array
    {
        $searchableParties = Party::query()
            ->where('kind', PartyKind::Event)
            ->orderBy('name')
            ->get(['id', 'name', 'expire_at'])
            ->map(fn (Party $availableParty): array => [
                'id' => $availableParty->id,
                'name' => $availableParty->name,
                'expired' => $availableParty->expire_at !== null && $availableParty->expire_at->isPast(),
            ])
            ->values();

        $parties = $searchableParties
            ->reject(fn (array $availableParty): bool => $availableParty['expired'])
            ->take(self::SIDEBAR_PARTIES)
            ->values();

        $defaultPartyId = $searchableParties->first()['id'] ?? null;
        $resolvedPartyId = $currentPartyId ?? $defaultPartyId;

        return [
            'currentPartyId' => $resolvedPartyId,
            'parties' => $parties,
            'searchableParties' => $searchableParties,
            'connectedApps' => fn (): Collection => $this->connectedApps->of(Auth::user()),
        ];
    }
}
