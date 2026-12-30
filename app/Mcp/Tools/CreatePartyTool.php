<?php

namespace App\Mcp\Tools;

use App\Http\Requests\StorePartyRequest;
use App\Mcp\Tools\Concerns\InteractsWithParties;
use App\Mcp\Tools\Concerns\RequiresWriteScope;
use App\Models\Party;
use App\Services\PartySources\PartySourceManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('create-party')]
#[Description('Creates a party and its online gallery, owned by the authenticated user.')]
#[IsDestructive(false)]
class CreatePartyTool extends Tool
{
    use InteractsWithParties, RequiresWriteScope;

    public function handle(Request $request, PartySourceManager $partySourceManager): Response|ResponseFactory
    {
        $storePartyRequest = new StorePartyRequest;

        $rules = $storePartyRequest->rules();

        $validated = $request->validate([
            'name' => [...$rules['name'], ...self::NAME_FORMAT],
            'expire_at' => $rules['expire_at'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'rental_id' => ['nullable', 'string', 'max:255'],
        ], [
            ...$storePartyRequest->messages(),
            'name.max' => 'The party name must not exceed 63 characters.',
            'name.regex' => self::NAME_FORMAT_MESSAGE,
        ]);

        $rentalId = Arr::pull($validated, 'rental_id');

        if ($rentalId !== null) {
            $rental = collect($partySourceManager->upcomingEvents())->firstWhere('id', $rentalId);

            if ($rental === null) {
                return Response::error('No rental of this week has this id. Use list-week-rentals to find it.');
            }

            if ($rental['already_imported']) {
                return Response::error("This rental already has a party, named \"{$rental['party_name']}\".");
            }
        }

        $party = DB::transaction(function () use ($validated, $request, $rentalId, $partySourceManager): Party {
            $party = Party::query()->create([
                ...$validated,
                'expire_at' => $this->toAppTimezone($validated['expire_at'] ?? null),
                'user_id' => $request->user()->id,
            ]);

            if ($rentalId !== null) {
                $partySourceManager->linkImportedParty($party, $rentalId);
            }

            return $party;
        });

        return Response::structured($this->partyData($party->loadCount('pictures')));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('Unique name, used as the subdomain of the gallery: lowercase letters, digits and hyphens only, such as "mariage-julie-et-marc".')
                ->max(63)
                ->required(),
            'display_name' => $schema->string()
                ->description('Title guests read on the gallery, such as "Mariage de Julie et Marc". The name is shown when omitted.')
                ->max(255),
            'description' => $schema->string()
                ->description('Short text shown under the title.')
                ->max(255),
            'expire_at' => $schema->string()
                ->format('date-time')
                ->description('When guests stop seeing the pictures, as an ISO 8601 date with its offset. The gallery never expires when omitted.'),
            'rental_id' => $schema->string()
                ->description('Id of the rental this gallery is for, as returned by list-week-rentals.')
                ->max(255),
        ];
    }
}
