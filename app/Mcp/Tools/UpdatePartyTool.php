<?php

namespace App\Mcp\Tools;

use App\Enums\PartyActivityType;
use App\Mcp\Tools\Concerns\InteractsWithParties;
use App\Mcp\Tools\Concerns\RequiresWriteScope;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update-party')]
#[Description('Updates a party. Omitted fields keep their value; null clears a field other than the name.')]
#[IsDestructive]
#[IsIdempotent(false)]
class UpdatePartyTool extends Tool
{
    use InteractsWithParties, RequiresWriteScope;

    public function handle(Request $request): Response|ResponseFactory
    {
        $name = $request->validate(['name' => ['required', 'string']])['name'];
        $party = $this->findParty($name);

        if ($party === null) {
            return $this->partyNotFound($name);
        }

        $validated = $request->validate([
            'new_name' => ['sometimes', 'required', 'string', ...self::NAME_FORMAT, Rule::unique('parties', 'name')->ignore($party->id)],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expire_at' => ['sometimes', 'nullable', 'date'],
        ], [
            'new_name.unique' => 'A party already uses this name.',
            'new_name.max' => 'The party name must not exceed 63 characters.',
            'new_name.regex' => self::NAME_FORMAT_MESSAGE,
        ]);

        $party->fill(Arr::only($validated, ['display_name', 'description']));

        if (array_key_exists('new_name', $validated)) {
            $party->name = $validated['new_name'];
        }

        if (array_key_exists('expire_at', $validated)) {
            $party->expire_at = $this->toAppTimezone($validated['expire_at']);
        }

        $party->save();

        if ($party->wasChanged(['display_name', 'description'])) {
            $party->recordActivity(PartyActivityType::MetadataUpdated);
        }

        return Response::structured($this->partyData($party));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('Exact current name of the party, as returned by list-parties.')
                ->required(),
            'new_name' => $schema->string()
                ->description('New name: lowercase letters, digits and hyphens only. This moves the gallery to another address and breaks the links and printed QR codes already handed out, so only send it when a rename was explicitly asked for.')
                ->max(63),
            'display_name' => $schema->string()
                ->description('Title guests read on the gallery.')
                ->max(255)
                ->nullable(),
            'description' => $schema->string()
                ->description('Short text shown under the title.')
                ->max(255)
                ->nullable(),
            'expire_at' => $schema->string()
                ->format('date-time')
                ->description('When guests stop seeing the pictures, as an ISO 8601 date with its offset. Null means never.')
                ->nullable(),
        ];
    }
}
