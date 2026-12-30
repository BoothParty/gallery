<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

const CLAUDE_CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

beforeEach(function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privateKey);

    config([
        'passport.private_key' => $privateKey,
        'passport.public_key' => openssl_pkey_get_details($key)['key'],
    ]);
});

function registerMcpClient(string $redirectUri = CLAUDE_CALLBACK): TestResponse
{
    return test()->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => [$redirectUri],
    ]);
}

function authorizeUrl(string $clientId, string $codeVerifier): string
{
    return '/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => CLAUDE_CALLBACK,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'some-state',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]);
}

/**
 * Goes through the whole sign-in as an AI client does, up to its tokens.
 *
 * @return array{client_id: string, access_token: string, refresh_token: string}
 */
function connectMcpClient(User $user, bool $canWrite = true, ?string $clientId = null): array
{
    $clientId ??= registerMcpClient()->assertCreated()->json('client_id');
    $codeVerifier = Str::random(64);

    test()->actingAs($user)->get(authorizeUrl($clientId, $codeVerifier))->assertOk();

    $callback = test()->post('/oauth/authorize', ['auth_token' => session('authToken'), 'write' => $canWrite])
        ->assertOk()
        ->assertViewIs('oauth.authorized')
        ->viewData('callbackUrl');

    expect($callback)->toStartWith(CLAUDE_CALLBACK);

    parse_str(parse_url($callback, PHP_URL_QUERY), $query);

    $tokens = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => CLAUDE_CALLBACK,
        'code_verifier' => $codeVerifier,
        'code' => $query['code'],
    ])->assertOk()->json();

    // From here on, only the token identifies the user.
    Auth::guard('web')->logout();

    return ['client_id' => $clientId, ...$tokens];
}

function callMcp(string $token): TestResponse
{
    return test()->withToken($token)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'create-party', 'arguments' => ['name' => 'gala-2026']],
    ]);
}

it('tells an unauthenticated client where to sign in', function () {
    $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized();

    $metadataUrl = route('mcp.oauth.protected-resource.nested', ['path' => 'mcp']);
    expect($response->headers->get('WWW-Authenticate'))->toContain($metadataUrl);

    $this->getJson($metadataUrl)->assertOk()->assertJsonPath('resource', url('/mcp'));
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', url('/oauth/authorize'))
        ->assertJsonPath('token_endpoint', url('/oauth/token'))
        ->assertJsonPath('registration_endpoint', url('/oauth/register'));
});

it('lets a client act for the user who consented', function () {
    $user = User::factory()->create();

    $tokens = connectMcpClient($user);

    expect($tokens['expires_in'])->toEqualWithDelta(86400, 5);

    callMcp($tokens['access_token'])
        ->assertOk()
        ->assertJsonPath('result.isError', false);

    $this->assertDatabaseHas('parties', ['name' => 'gala-2026', 'user_id' => $user->id]);
});

it('renews an access token', function () {
    $tokens = connectMcpClient(User::factory()->create());

    $renewed = $this->post('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $tokens['client_id'],
        'refresh_token' => $tokens['refresh_token'],
    ])->assertOk()->json('access_token');

    callMcp($renewed)->assertOk();
});

it('rejects the token once revoked or left without its user, without reporting it', function (Closure $invalidate) {
    Exceptions::fake();
    $user = User::factory()->create();
    $token = connectMcpClient($user)['access_token'];

    $invalidate($user);

    callMcp($token)->assertUnauthorized();
    Exceptions::assertNothingReported();
    $this->assertDatabaseMissing('parties', ['name' => 'gala-2026']);
})->with([
    'revoked' => [fn () => Passport::token()->newQuery()->sole()->revoke()],
    'user deleted' => [fn (User $user) => $user->delete()],
]);

it('keeps the API closed to the tokens of AI clients', function () {
    $token = connectMcpClient(User::factory()->create())['access_token'];

    $this->withToken($token)->getJson('/api/parties')->assertUnauthorized();
});

it('sends a signed-out user to the login, then back to the consent', function () {
    $url = authorizeUrl(registerMcpClient()->json('client_id'), Str::random(64));

    $this->get($url)->assertRedirect(route('login'));

    expect(session('url.intended'))->toContain('/oauth/authorize');
});

it('shows who asks for access, for whom and where it is sent', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(authorizeUrl(registerMcpClient()->json('client_id'), Str::random(64)))
        ->assertOk()
        ->assertSee(['Claude', $user->email, 'claude.ai']);
});

it('only lets a client read when the user leaves writing out', function () {
    callMcp(connectMcpClient(User::factory()->create(), canWrite: false)['access_token'])
        ->assertJsonPath('error.message', 'Tool [create-party] not found.');

    $this->assertDatabaseMissing('parties', ['name' => 'gala-2026']);
});

it('asks for consent again when a client reconnects', function () {
    $user = User::factory()->create();
    $clientId = connectMcpClient($user)['client_id'];

    $this->actingAs($user)
        ->get(authorizeUrl($clientId, Str::random(64)))
        ->assertOk()
        ->assertViewIs('oauth.authorize');
});

it('takes back the rights left out when a client reconnects', function () {
    $user = User::factory()->create();
    $former = connectMcpClient($user);
    $current = connectMcpClient($user, canWrite: false, clientId: $former['client_id']);

    $this->actingAs($user)->get('/admin/users')
        ->assertInertia(fn ($page) => $page
            ->has('connectedApps', 1)
            ->where('connectedApps.0.can_write', false)
        );
    Auth::guard('web')->logout();

    callMcp($former['access_token'])->assertUnauthorized();
    $this->post('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $former['client_id'],
        'refresh_token' => $former['refresh_token'],
    ])->assertBadRequest();

    Auth::forgetGuards();
    callMcp($current['access_token'])->assertJsonPath('error.message', 'Tool [create-party] not found.');
});

it('hands out no code when the user declines', function () {
    $this->actingAs(User::factory()->create())
        ->get(authorizeUrl(registerMcpClient()->json('client_id'), Str::random(64)))
        ->assertOk();

    $callback = $this->delete('/oauth/authorize', ['auth_token' => session('authToken')])
        ->assertOk()
        ->assertViewIs('oauth.denied')
        ->assertSee('Revenir à Claude')
        ->viewData('callbackUrl');

    expect($callback)->toContain('error=access_denied')->not->toContain('code=');
    $this->assertDatabaseEmpty('oauth_auth_codes');
});

it('explains a request it cannot trust instead of redirecting', function (Closure $url) {
    $this->actingAs(User::factory()->create())
        ->get($url(registerMcpClient()->json('client_id')))
        ->assertClientError()
        ->assertViewIs('oauth.invalid');
})->with([
    'unknown client' => [fn () => authorizeUrl((string) Str::uuid(), Str::random(64))],
    'foreign redirect' => [fn (string $clientId) => str_replace('claude.ai', 'evil.example', authorizeUrl($clientId, Str::random(64)))],
]);

it('refuses an answer to a request that is no longer pending', function (string $method) {
    $this->actingAs(User::factory()->create())
        ->{$method}('/oauth/authorize', ['auth_token' => 'stale'])
        ->assertBadRequest()
        ->assertViewIs('oauth.invalid');

    $this->assertDatabaseEmpty('oauth_auth_codes');
})->with(['post', 'delete']);

// ── Connected apps ───────────────────────────────────────────────────────────

it('lists the apps the user connected, and only theirs', function () {
    $user = User::factory()->create();
    $clientId = connectMcpClient($user, canWrite: false)['client_id'];
    connectMcpClient(User::factory()->create());

    $this->actingAs($user)->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('connectedApps', 1)
            ->where('connectedApps.0.id', $clientId)
            ->where('connectedApps.0.name', 'Claude')
            ->where('connectedApps.0.host', 'claude.ai')
            ->where('connectedApps.0.can_write', false)
        );
});

it('dates the last call of a connected app', function () {
    $this->freezeSecond();
    $user = User::factory()->create();
    $tokens = connectMcpClient($user);

    $this->travel(2)->hours();
    callMcp($tokens['access_token'])->assertOk();
    $usedAt = now()->toIso8601String();
    $this->travel(3)->hours();

    $this->actingAs($user)->get('/admin/users')
        ->assertInertia(fn ($page) => $page->where('connectedApps.0.last_used_at', $usedAt));
});

it('disconnects an app for good', function () {
    $user = User::factory()->create();
    $tokens = connectMcpClient($user);

    $this->actingAs($user)->from('/admin/users')->delete('/admin/connected-apps/'.$tokens['client_id'])
        ->assertRedirect('/admin/users');
    $this->get('/admin/users')->assertInertia(fn ($page) => $page->has('connectedApps', 0));

    Auth::guard('web')->logout();

    callMcp($tokens['access_token'])->assertUnauthorized();
    $this->post('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $tokens['client_id'],
        'refresh_token' => $tokens['refresh_token'],
    ])->assertBadRequest();
});

it('does not let a user disconnect the app of another', function () {
    $tokens = connectMcpClient(User::factory()->create());

    $this->actingAs(User::factory()->create())->delete('/admin/connected-apps/'.$tokens['client_id']);
    Auth::guard('web')->logout();

    callMcp($tokens['access_token'])->assertOk();
});

it('registers the known clients', function (string $redirectUri) {
    registerMcpClient($redirectUri)->assertCreated();
})->with([
    'https://chatgpt.com/connector_platform_oauth_redirect',
    'http://localhost:54321/callback',
    'http://127.0.0.1:33418/',
    'cursor://anysphere.cursor-retrieval/oauth/callback',
]);

it('refuses to register a client that is called back elsewhere', function (string $redirectUri) {
    registerMcpClient($redirectUri)->assertBadRequest()->assertJsonPath('error', 'invalid_redirect_uri');

    $this->assertDatabaseEmpty('oauth_clients');
})->with([
    'https://evil.example/callback',
    'https://claude.ai.evil.example/callback',
    'evil://callback',
]);
