<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\InteractsWithParties;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-party')]
#[Description('Returns one party by its exact name: gallery address, owner, picture count and expiry.')]
#[IsReadOnly]
class GetPartyTool extends Tool
{
    use InteractsWithParties;

    public function handle(Request $request): Response|ResponseFactory
    {
        $name = $request->validate(['name' => ['required', 'string']])['name'];
        $party = $this->findParty($name);

        return $party === null
            ? $this->partyNotFound($name)
            : Response::structured($this->partyData($party));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('Exact name of the party, as returned by list-parties.')
                ->required(),
        ];
    }
}
