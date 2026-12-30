<?php

use App\Enums\PartyActivityType;
use App\Mcp\Servers\GalleryServer;
use App\Mcp\Tools\CreatePartyTool;
use App\Mcp\Tools\GetPartyTool;
use App\Mcp\Tools\ListPartiesTool;
use App\Mcp\Tools\ListWeekRentalsTool;
use App\Mcp\Tools\UpdatePartyTool;
use App\Models\Party;
use App\Models\User;
use App\Services\PartySources\NotionPartySource;
use App\Services\PartySources\PartySourceEvent;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Mockery\MockInterface;

/**
 * A user whose client was allowed to create and edit.
 */
function writer(?User $user = null): User
{
    return ($user ?? User::factory()->create())
        ->withAccessToken(new AccessToken(['oauth_scopes' => ['mcp:use', GalleryServer::WRITE_SCOPE]]));
}

// ── Endpoint ─────────────────────────────────────────────────────────────────

it('rejects unauthenticated requests', function () {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized();
});

it('rejects the Sanctum tokens of the API', function () {
    $token = User::factory()->create()->createToken('n8n')->plainTextToken;

    $this->withToken($token)
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized();
});

it('serves the party tools to a client signed in with OAuth', function () {
    Passport::actingAs(User::factory()->create(), ['mcp:use', GalleryServer::WRITE_SCOPE]);

    $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertOk();

    expect($response->json('result.tools.*.name'))
        ->toBe(['list-parties', 'list-week-rentals', 'get-party', 'create-party', 'update-party']);
});

it('hides the writing tools from a client allowed to read only', function (string $tool) {
    $party = Party::factory()->create(['name' => 'gala', 'display_name' => 'Untouched']);
    Passport::actingAs(User::factory()->create(), ['mcp:use']);

    GalleryServer::tool($tool, ['name' => 'gala', 'display_name' => 'Changed'])->assertNotRegistered();

    expect($party->refresh()->display_name)->toBe('Untouched');
})->with([CreatePartyTool::class, UpdatePartyTool::class]);

// ── List ─────────────────────────────────────────────────────────────────────

it('lists the parties newest first, without the transfers', function () {
    $older = Party::factory()->create();
    $newer = Party::factory()->create();
    Party::factory()->transfer()->create();

    GalleryServer::tool(ListPartiesTool::class)
        ->assertOk()
        ->assertStructuredContentCount(2, 'parties')
        ->assertStructuredContentPath('parties.0.name', $newer->name)
        ->assertStructuredContentPath('parties.1.name', $older->name)
        ->assertStructuredContentPath('total', 2);
});

it('searches the parties by name and display name', function (string $search) {
    Party::factory()->create(['name' => 'mariage-julie', 'display_name' => 'Les noces de Marc']);
    Party::factory()->create(['name' => 'gala-2026', 'display_name' => null]);

    GalleryServer::tool(ListPartiesTool::class, ['search' => $search])
        ->assertOk()
        ->assertStructuredContentCount(1, 'parties')
        ->assertStructuredContentPath('parties.0.name', 'mariage-julie');
})->with(['julie', 'noces']);

it('paginates the parties', function () {
    $oldest = Party::factory()->create();
    Party::factory()->count(2)->create();

    GalleryServer::tool(ListPartiesTool::class, ['per_page' => 2, 'page' => 2])
        ->assertOk()
        ->assertStructuredContentCount(1, 'parties')
        ->assertStructuredContentPath('parties.0.name', $oldest->name)
        ->assertStructuredContentPath('last_page', 2);
});

it('caps the number of parties per page', function () {
    GalleryServer::tool(ListPartiesTool::class, ['per_page' => 101])->assertHasErrors();
});

// ── Get ──────────────────────────────────────────────────────────────────────

it('returns a party without the secret of its host link', function () {
    $party = Party::factory()->withOwner()->expired()->create(['name' => 'gala-2026']);

    GalleryServer::tool(GetPartyTool::class, ['name' => 'gala-2026'])
        ->assertOk()
        ->assertStructuredContentPath('public_url', $party->publicUrl())
        ->assertStructuredContentPath('owner', $party->user->name)
        ->assertStructuredContentPath('pictures_count', 0)
        ->assertStructuredContentPath('is_expired', true)
        ->assertDontSee($party->host_token);
});

it('does not reach a missing party or a transfer', function (string $tool) {
    $transfer = Party::factory()->transfer()->create(['display_name' => 'Untouched']);

    foreach (['unknown-party', $transfer->name] as $name) {
        GalleryServer::actingAs(writer())->tool($tool, ['name' => $name, 'display_name' => 'Changed'])
            ->assertHasErrors(["No party is named \"{$name}\". Use list-parties to find its exact name."]);
    }

    expect($transfer->refresh()->display_name)->toBe('Untouched');
})->with([GetPartyTool::class, UpdatePartyTool::class]);

// ── Create ───────────────────────────────────────────────────────────────────

it('creates a party owned by the authenticated user', function () {
    $user = User::factory()->create();

    GalleryServer::actingAs(writer($user))
        ->tool(CreatePartyTool::class, [
            'name' => 'mariage-julie',
            'display_name' => 'Mariage de Julie',
            'description' => 'Merci à tous',
            'expire_at' => '2027-06-01T00:00:00+02:00',
        ])
        ->assertOk()
        ->assertStructuredContentPath('owner', $user->name)
        ->assertStructuredContentPath('expire_at', '2027-05-31T22:00:00+00:00');

    $this->assertDatabaseHas('parties', [
        'name' => 'mariage-julie',
        'kind' => 'event',
        'display_name' => 'Mariage de Julie',
        'description' => 'Merci à tous',
        'user_id' => $user->id,
        'expire_at' => '2027-05-31 22:00:00',
    ]);
});

it('creates a party from its name alone', function () {
    GalleryServer::actingAs(writer())
        ->tool(CreatePartyTool::class, ['name' => 'gala-2026'])
        ->assertOk()
        ->assertStructuredContentPath('expire_at', null);
});

it('rejects an invalid party', function (array $arguments, string $message) {
    Party::factory()->create(['name' => 'taken']);

    GalleryServer::actingAs(writer())
        ->tool(CreatePartyTool::class, $arguments)
        ->assertHasErrors([$message]);

    expect(Party::query()->count())->toBe(1);
})->with([
    'missing name' => [[], 'Please provide a party name.'],
    'name already used' => [['name' => 'taken'], 'A party already uses this name.'],
    'invalid expiry' => [['name' => 'gala', 'expire_at' => 'not-a-date'], 'The expiry date must be a valid date.'],
]);

// ── Rentals of the week ──────────────────────────────────────────────────────

/**
 * Serves one rental in place of Notion; linking it stays the real thing.
 */
function weekRental(string $title, ?string $galleryName = null): void
{
    config()->set('party.sources', ['notion' => NotionPartySource::class]);

    test()->partialMock(NotionPartySource::class, fn (MockInterface $source) => $source
        ->shouldReceive('events')
        ->andReturn([new PartySourceEvent('page-1', $title, now()->addDay()->toImmutable(), $galleryName, 'https://www.notion.so/page1')]));
}

it('creates the gallery of a rental once, linked to its Notion page', function () {
    weekRental('Mariage Pinel');

    GalleryServer::tool(ListWeekRentalsTool::class)
        ->assertOk()
        ->assertStructuredContentPath('rentals.0.id', 'notion:page-1')
        ->assertStructuredContentPath('rentals.0.party_name', null)
        ->assertStructuredContentPath('rentals.0.suggested_name', 'mariage-pinel');

    $create = fn (string $name) => GalleryServer::actingAs(writer())
        ->tool(CreatePartyTool::class, ['name' => $name, 'rental_id' => 'notion:page-1']);

    $create('mariage-pinel')->assertOk();
    $create('mariage-pinel-bis')->assertHasErrors(['This rental already has a party, named "mariage-pinel".']);

    expect(Party::query()->sole()->notionLink)
        ->page_id->toBe('page-1')
        ->title->toBe('Mariage Pinel');
    GalleryServer::tool(ListWeekRentalsTool::class)->assertStructuredContentPath('rentals.0.party_name', 'mariage-pinel');
});

it('suggests the gallery name filled in Notion, made a valid subdomain', function () {
    weekRental('Mariage Pinel', 'Élodie & Marc 2026');

    GalleryServer::tool(ListWeekRentalsTool::class)
        ->assertStructuredContentPath('rentals.0.suggested_name', 'elodie-marc-2026');
});

it('creates nothing for a rental that is not of this week', function () {
    weekRental('Mariage Pinel');

    GalleryServer::actingAs(writer())
        ->tool(CreatePartyTool::class, ['name' => 'gala', 'rental_id' => 'notion:other'])
        ->assertHasErrors(['No rental of this week has this id. Use list-week-rentals to find it.']);

    $this->assertDatabaseEmpty('parties');
});

// ── Update ───────────────────────────────────────────────────────────────────

it('updates only the given fields and logs the metadata change', function () {
    $expireAt = now()->addMonth()->startOfMinute();
    $party = Party::factory()->expiresAt($expireAt)->create(['name' => 'gala', 'description' => 'Keep me']);

    GalleryServer::actingAs(writer())->tool(UpdatePartyTool::class, ['name' => 'gala', 'display_name' => 'Le gala'])
        ->assertOk()
        ->assertStructuredContentPath('display_name', 'Le gala');

    $party->refresh();

    expect($party->name)->toBe('gala')
        ->and($party->display_name)->toBe('Le gala')
        ->and($party->description)->toBe('Keep me')
        ->and($party->expire_at->equalTo($expireAt))->toBeTrue()
        ->and($party->activities()->where('type', PartyActivityType::MetadataUpdated)->count())->toBe(1);
});

it('renames a party and clears its expiry', function () {
    $party = Party::factory()->expired()->create(['name' => 'gala']);

    GalleryServer::actingAs(writer())->tool(UpdatePartyTool::class, ['name' => 'gala', 'new_name' => 'gala-2026', 'expire_at' => null])
        ->assertOk()
        ->assertStructuredContentPath('name', 'gala-2026');

    expect($party->refresh()->name)->toBe('gala-2026')
        ->and($party->expire_at)->toBeNull()
        ->and($party->activities()->count())->toBe(0);
});

it('rejects a rename to a name already used', function () {
    Party::factory()->create(['name' => 'taken']);
    $party = Party::factory()->create(['name' => 'gala']);

    GalleryServer::actingAs(writer())->tool(UpdatePartyTool::class, ['name' => 'gala', 'new_name' => 'taken'])
        ->assertHasErrors(['A party already uses this name.']);

    expect($party->refresh()->name)->toBe('gala');
});

it('rejects a name that cannot be a subdomain', function (string $name) {
    Party::factory()->create(['name' => 'gala']);

    GalleryServer::actingAs(writer())->tool(CreatePartyTool::class, ['name' => $name])->assertHasErrors();
    GalleryServer::actingAs(writer())->tool(UpdatePartyTool::class, ['name' => 'gala', 'new_name' => $name])->assertHasErrors();

    expect(Party::query()->pluck('name')->all())->toBe(['gala']);
})->with([
    'spaces and symbols' => 'Mariage Julie & Marc',
    'uppercase' => 'Gala',
    'accent' => 'soirée',
    'dot' => 'gala.2026',
    'leading hyphen' => '-gala',
    'trailing hyphen' => 'gala-',
    'trailing newline' => "gala-2026\n",
    'longer than a DNS label' => str_repeat('a', 64),
]);

it('still updates a party whose older name is not a valid subdomain', function () {
    $party = Party::factory()->create(['name' => 'Old Name']);

    GalleryServer::actingAs(writer())->tool(UpdatePartyTool::class, ['name' => 'Old Name', 'display_name' => 'Changed'])->assertOk();

    expect($party->refresh()->display_name)->toBe('Changed');
});
