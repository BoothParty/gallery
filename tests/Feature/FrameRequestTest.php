<?php

use App\Enums\FrameLayer;
use App\Enums\FrameRequestMode;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FramePage;
use App\Models\FrameRequest;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Queue::fake([ComposeFramePreviews::class]);
});

/**
 * A frame the client's page shows.
 */
function requestableFrame(array $attributes = []): Frame
{
    $frame = Frame::factory()->published()->create($attributes);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}")->create());
    $frame->forceFill([
        Frame::thumbnailColumn(FrameVariant::Single) => "frames/{$frame->uuid}/x1-composed-thumb.webp",
        Frame::previewColumn(FrameVariant::Single) => "frames/{$frame->uuid}/x1-composed.webp",
    ])->save();

    return $frame;
}

/**
 * @param  array<string, mixed>  $data
 */
function sendRequest(FrameLink $link, array $data): TestResponse
{
    return test()->from($link->publicUrl())->post(route('frame-links.requests.store', $link->token), [
        'client_name' => 'Camille Martin',
        'client_email' => 'camille@example.com',
        ...$data,
    ]);
}

it('records the frame chosen, with the comment and who to answer', function () {
    $link = FrameLink::factory()->create();
    $frame = requestableFrame();

    sendRequest($link, ['mode' => 'one', 'frames' => [$frame->uuid], 'comment' => 'Avec nos prénoms.'])
        ->assertRedirect($link->publicUrl())
        ->assertSessionHasNoErrors();

    $request = $link->requests()->sole();
    expect($request->mode)->toBe(FrameRequestMode::One)
        ->and($request->comment)->toBe('Avec nos prénoms.')
        ->and($request->client_name)->toBe('Camille Martin')
        ->and($request->client_email)->toBe('camille@example.com')
        ->and($request->frames->modelKeys())->toBe([$frame->id]);
});

it('records the favourites in the order they were listed', function () {
    $link = FrameLink::factory()->create();
    [$first, $second] = [requestableFrame(), requestableFrame()];

    sendRequest($link, ['mode' => 'favorites', 'frames' => [$second->uuid, $first->uuid]])->assertSessionHasNoErrors();

    expect($link->requests()->sole()->frames->modelKeys())->toBe([$second->id, $first->id])
        ->and($link->requests()->sole()->comment)->toBeNull();
});

it('records an idea of the client’s own without frames', function () {
    $link = FrameLink::factory()->create();

    sendRequest($link, ['mode' => 'custom', 'frames' => [requestableFrame()->uuid], 'comment' => 'Bleu marine et or.'])->assertSessionHasNoErrors();

    expect($link->requests()->sole()->frames)->toBeEmpty();
});

it('turns down an incomplete request', function (array $data, string $field) {
    $link = FrameLink::factory()->create();

    sendRequest($link, $data)->assertSessionHasErrors($field);

    expect(FrameRequest::query()->count())->toBe(0);
})->with([
    'no name' => [['mode' => 'custom', 'comment' => 'Idée', 'client_name' => ''], 'client_name'],
    'a bad email' => [['mode' => 'custom', 'comment' => 'Idée', 'client_email' => 'camille'], 'client_email'],
    'an idea not described' => [['mode' => 'custom'], 'comment'],
    'no favourite' => [['mode' => 'favorites', 'frames' => []], 'frames'],
    'two frames chosen' => [fn () => ['mode' => 'one', 'frames' => [requestableFrame()->uuid, requestableFrame()->uuid]], 'frames'],
    'a frame clients cannot see' => [fn () => ['mode' => 'one', 'frames' => [Frame::factory()->create()->uuid]], 'frames'],
    'a frame whose images are not composed yet' => [fn () => ['mode' => 'one', 'frames' => [tap(requestableFrame(), fn (Frame $frame) => $frame->forceFill([Frame::previewColumn(FrameVariant::Single) => null])->save())->uuid]], 'frames'],
    'a frame that is not a uuid' => [['mode' => 'one', 'frames' => ['unknown']], 'frames.0'],
    'an unknown mode' => [['mode' => 'other'], 'mode'],
]);

it('answers 404 for an unknown token', function () {
    $this->post(route('frame-links.requests.store', 'unknown'), ['mode' => 'custom'])->assertNotFound();
});

it('limits how fast requests can be sent', function () {
    expect(Route::getRoutes()->getByName('frame-links.requests.store')->gatherMiddleware())->toContain('throttle:frame-requests');
});

it('fills in the client from the link', function () {
    $link = FrameLink::factory()->create(['client_name' => 'Camille Martin', 'client_email' => 'camille@example.com']);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page
            ->where('link.client_name', 'Camille Martin')
            ->where('link.client_email', 'camille@example.com'));
});
