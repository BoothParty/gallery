<?php

use App\Models\CanvaConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    config(['services.canva.client_id' => 'OC-test', 'services.canva.client_secret' => 'secret']);
});

it('redirects to Canva with PKCE, state and the scopes', function () {
    $response = $this->get(route('admin.canva.connect'));

    $location = $response->assertRedirect()->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://www.canva.com/api/oauth/authorize?')
        ->and($query)->toMatchArray([
            'client_id' => 'OC-test',
            'response_type' => 'code',
            'code_challenge_method' => 'S256',
            'scope' => 'folder:read folder:write design:meta:read design:content:read design:content:write',
            'redirect_uri' => route('admin.canva.callback'),
        ])
        ->and($query['state'])->toBe(session('canva.state'))
        ->and($query['code_challenge'])->toBe(rtrim(strtr(base64_encode(hash('sha256', session('canva.verifier'), true)), '+/', '-_'), '='));
});

it('stores the encrypted tokens on callback', function () {
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 14400])]);
    session(['canva.state' => 'abc', 'canva.verifier' => str_repeat('v', 64)]);

    $this->get(route('admin.canva.callback', ['code' => 'code-1', 'state' => 'abc']))
        ->assertRedirect(route('admin.frames.index'));

    $connection = CanvaConnection::current();

    expect($connection->access_token)->toBe('at-1')
        ->and($connection->user_id)->toBe($this->user->id)
        ->and($connection->expires_at->isFuture())->toBeTrue()
        ->and(DB::table('canva_connections')->value('refresh_token'))->not->toBe('rt-1')
        ->and($connection->toArray())->not->toHaveKeys(['access_token', 'refresh_token']);
    Http::assertSent(fn ($request) => $request['grant_type'] === 'authorization_code'
        && $request['code_verifier'] === str_repeat('v', 64)
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('OC-test:secret')));
});

it('replaces an existing connection', function () {
    CanvaConnection::factory()->create();
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'at-2', 'refresh_token' => 'rt-2', 'expires_in' => 14400])]);
    session(['canva.state' => 'abc', 'canva.verifier' => str_repeat('v', 64)]);

    $this->get(route('admin.canva.callback', ['code' => 'code-1', 'state' => 'abc']));

    expect(CanvaConnection::count())->toBe(1)
        ->and(CanvaConnection::current()->access_token)->toBe('at-2');
});

it('creates nothing on a wrong state or a refusal', function () {
    session(['canva.state' => 'abc', 'canva.verifier' => 'v']);

    $this->get(route('admin.canva.callback', ['code' => 'x', 'state' => 'other']))->assertRedirect(route('admin.frames.index'));

    session(['canva.state' => 'abc', 'canva.verifier' => 'v']);
    $this->get(route('admin.canva.callback', ['error' => 'access_denied', 'state' => 'abc']))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
});

it('creates nothing on a malformed code', function () {
    session(['canva.state' => 'abc', 'canva.verifier' => 'v']);
    Http::fake();

    $this->get(route('admin.canva.callback', ['code' => ['x'], 'state' => 'abc']))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
    Http::assertNothingSent();
});

it('creates nothing when Canva turns the code down', function () {
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    session(['canva.state' => 'abc', 'canva.verifier' => 'v']);

    $this->get(route('admin.canva.callback', ['code' => 'x', 'state' => 'abc']))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
});

it('disconnects', function () {
    CanvaConnection::factory()->create();

    $this->delete(route('admin.canva.connection.destroy'))->assertRedirect(route('admin.frames.index'));

    expect(CanvaConnection::count())->toBe(0);
});

it('answers 404 when Canva is not configured', function () {
    config(['services.canva.client_id' => null]);

    $this->get(route('admin.canva.connect'))->assertNotFound();
    $this->get(route('admin.canva.callback'))->assertNotFound();
    $this->delete(route('admin.canva.connection.destroy'))->assertNotFound();
});
