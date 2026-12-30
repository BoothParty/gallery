<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\InteractsWithParties;
use App\Models\Party;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-parties')]
#[Description('Lists the parties, newest first, optionally narrowed by a search on their name and display name.')]
#[IsReadOnly]
class ListPartiesTool extends Tool
{
    use InteractsWithParties;

    private const DEFAULT_PER_PAGE = 25;

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $parties = $this->parties()
            ->when($validated['search'] ?? null, fn (Builder $query, string $search) => $query->whereAny(
                ['name', 'display_name'],
                'like',
                "%{$search}%",
            ))
            ->latest('id')
            ->paginate(
                perPage: $validated['per_page'] ?? self::DEFAULT_PER_PAGE,
                page: $validated['page'] ?? 1,
            );

        return Response::structured([
            'parties' => $parties->getCollection()->map(fn (Party $party): array => $this->partyData($party))->all(),
            'total' => $parties->total(),
            'page' => $parties->currentPage(),
            'last_page' => $parties->lastPage(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()
                ->description('Text to look for in the name or the display name.'),
            'page' => $schema->integer()
                ->description('Page to return, starting at 1.')
                ->min(1)
                ->default(1),
            'per_page' => $schema->integer()
                ->description('Parties per page.')
                ->min(1)
                ->max(100)
                ->default(self::DEFAULT_PER_PAGE),
        ];
    }
}
