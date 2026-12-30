<?php

namespace App\Mcp\Tools\Concerns;

use App\Enums\PartyKind;
use App\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Response;

trait InteractsWithParties
{
    /**
     * The name is the gallery's subdomain, so it has to be a valid DNS label.
     */
    private const NAME_FORMAT = ['max:63', 'regex:/^[a-z0-9]+(-+[a-z0-9]+)*$/D'];

    private const NAME_FORMAT_MESSAGE = 'The party name may only contain lowercase letters, digits and hyphens, and must start and end with a letter or a digit.';

    /**
     * Transfers share the table but are named by an unguessable uuid and
     * managed on their own page, so the party tools leave them out.
     *
     * @return Builder<Party>
     */
    private function parties(): Builder
    {
        return Party::query()
            ->where('kind', PartyKind::Event)
            ->with('user:id,name')
            ->withCount('pictures');
    }

    private function findParty(string $name): ?Party
    {
        return $this->parties()->firstWhere('name', $name);
    }

    private function partyNotFound(string $name): Response
    {
        return Response::error("No party is named \"{$name}\". Use list-parties to find its exact name.");
    }

    /**
     * Agents send dates with the offset of the person they talk to, which the
     * model would drop when storing them.
     */
    private function toAppTimezone(?string $date): ?Carbon
    {
        return $date === null ? null : Carbon::parse($date)->setTimezone(config('app.timezone'));
    }

    /**
     * The host's edit link stays out: it carries a secret token.
     *
     * @return array{name: string, display_name: string|null, description: string|null, public_url: string, owner: string|null, pictures_count: int, expire_at: string|null, is_expired: bool, created_at: string|null}
     */
    private function partyData(Party $party): array
    {
        return [
            'name' => $party->name,
            'display_name' => $party->display_name,
            'description' => $party->description,
            'public_url' => $party->publicUrl(),
            'owner' => $party->user?->name,
            'pictures_count' => $party->pictures_count,
            'expire_at' => $party->expire_at?->toIso8601String(),
            'is_expired' => $party->hidePictures(),
            'created_at' => $party->created_at?->toIso8601String(),
        ];
    }
}
