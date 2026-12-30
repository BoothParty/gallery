<?php

use App\Mcp\Servers\GalleryServer;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['name' => 'Jane Doe']));
});

/**
 * An app the signed-in user has allowed.
 *
 * @param  list<string>  $scopes
 */
function connectedApp(string $name, string $redirectUri, array $scopes): Client
{
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient($name, [$redirectUri], confidential: false);

    Passport::token()->forceFill([
        'id' => Str::random(80),
        'user_id' => auth()->id(),
        'client_id' => $client->id,
        'scopes' => $scopes,
        'revoked' => false,
        'expires_at' => now()->addDay(),
    ])->save();

    return $client;
}

it('revokes a connected app from the account menu', function () {
    connectedApp('Claude', 'https://claude.ai/api/mcp/auth_callback', ['mcp:use', GalleryServer::WRITE_SCOPE]);
    connectedApp('Cursor', 'http://localhost/callback', ['mcp:use']);

    $page = browserPage(fn () => visit(route('admin.users.index')));

    $page->click('Jane Doe')
        ->click('Connected apps')
        ->assertSee('claude.ai')
        ->click('[aria-label="Revoke Claude"]')
        ->assertSee('Revoke the access of Claude?')
        ->click('Revoke access')
        ->assertSee('Access of Claude revoked')
        ->assertDontSee('claude.ai')
        ->assertSee('Cursor')
        ->assertNoJavaScriptErrors();

    expect(Passport::token()->newQuery()->where('revoked', false)->with('client')->get()->pluck('client.name')->all())
        ->toBe(['Cursor']);
});
