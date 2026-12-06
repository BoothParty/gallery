<?php

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\CanvaConnection;
use App\Services\Canva;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test', 'services.canva.client_secret' => 'secret']);
});

it('refreshes the token once, under a lock, when it is about to expire', function () {
    CanvaConnection::factory()->create(['access_token' => 'old', 'refresh_token' => 'rt-1', 'expires_at' => now()->addMinute()]);
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'new', 'refresh_token' => 'rt-2', 'expires_in' => 14400])]);

    $canva = app(Canva::class);

    expect($canva->accessToken())->toBe('new')
        ->and($canva->accessToken())->toBe('new')
        ->and(CanvaConnection::current()->refresh_token)->toBe('rt-2');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'rt-1');
});

it('uses the stored token while it is still good', function () {
    CanvaConnection::factory()->create(['access_token' => 'good', 'expires_at' => now()->addHour()]);
    Http::fake();

    expect(app(Canva::class)->accessToken())->toBe('good');
    Http::assertNothingSent();
});

it('drops the connection when Canva refuses the refresh', function () {
    CanvaConnection::factory()->create(['expires_at' => now()->subMinute()]);
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(Canva::class)->accessToken())->toThrow(CanvaDisconnected::class)
        ->and(CanvaConnection::count())->toBe(0);
});

it('throws CanvaDisconnected without a connection', function () {
    app(Canva::class)->accessToken();
})->throws(CanvaDisconnected::class);

it('follows the folder continuation', function () {
    CanvaConnection::factory()->create(['access_token' => 'at']);
    Http::fakeSequence('api.canva.com/rest/v1/folders/*')
        ->push(['items' => [['type' => 'design', 'design' => ['id' => 'D1']]], 'continuation' => 'next'])
        ->push(['items' => [['type' => 'design', 'design' => ['id' => 'D2']]]]);

    expect(app(Canva::class)->folderDesigns('F1')->pluck('id')->all())->toBe(['D1', 'D2']);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/folders/F1/items')
        && $request['item_types'] === 'design'
        && $request['sort_by'] === 'modified_descending'
        && $request->hasHeader('Authorization', 'Bearer at'));
    Http::assertSent(fn ($request) => ($request['continuation'] ?? null) === 'next');
});

it('creates an export and reads it back', function () {
    CanvaConnection::factory()->create();
    Http::fake([
        'api.canva.com/rest/v1/exports' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
        'api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'success', 'urls' => ['https://x/1.png']]]),
    ]);

    $canva = app(Canva::class);

    expect($canva->createExport('D1', ['type' => 'png', 'height' => 1600]))->toBe('E1')
        ->and($canva->export('E1'))->toBe(['status' => 'success', 'urls' => ['https://x/1.png']]);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['design_id'] === 'D1' && $request['format'] === ['type' => 'png', 'height' => 1600]);
});

it('turns a 429 into CanvaRateLimited', function () {
    CanvaConnection::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports' => Http::response([], 429)]);

    app(Canva::class)->createExport('D1', ['type' => 'png']);
})->throws(CanvaRateLimited::class);

it('refreshes and retries once when the API answers 401', function () {
    CanvaConnection::factory()->create(['access_token' => 'stale', 'refresh_token' => 'rt-1']);
    Http::fake([
        'api.canva.com/rest/v1/oauth/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'rt-2', 'expires_in' => 14400]),
        'api.canva.com/rest/v1/exports/E1' => Http::sequence()
            ->push([], 401)
            ->push(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
    ]);

    expect(app(Canva::class)->export('E1'))->toBe(['status' => 'in_progress', 'urls' => []]);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/exports/E1') && $request->hasHeader('Authorization', 'Bearer fresh'));
});

it('keeps the connection when Canva fails or rate limits the refresh', function (int $status, string $exception) {
    CanvaConnection::factory()->create(['expires_at' => now()->subMinute()]);
    Http::fake(['api.canva.com/rest/v1/oauth/token' => Http::response([], $status)]);

    expect(fn () => app(Canva::class)->accessToken())->toThrow($exception)
        ->and(CanvaConnection::count())->toBe(1);
})->with([
    'outage' => [503, RequestException::class],
    'rate limit' => [429, CanvaRateLimited::class],
]);
