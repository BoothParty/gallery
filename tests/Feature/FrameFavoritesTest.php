<?php

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FramePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Queue::fake([ComposeFramePreviews::class]);
});

/**
 * A frame the client's page shows.
 */
function heartableFrame(array $attributes = []): Frame
{
    $frame = Frame::factory()->published()->create($attributes);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, FramePage::factory()->for($frame)->downloaded("frames/{$frame->id}")->create());
    $frame->forceFill([
        Frame::thumbnailColumn(FrameVariant::Single) => "frames/{$frame->uuid}/x1-composed-thumb.webp",
        Frame::previewColumn(FrameVariant::Single) => "frames/{$frame->uuid}/x1-composed.webp",
    ])->save();

    return $frame;
}

it('refuses a heart on a frame the page does not show yet, its images not composed', function () {
    $link = FrameLink::factory()->create();
    $frame = heartableFrame();
    $frame->forceFill([Frame::previewColumn(FrameVariant::Single) => null])->save();

    $this->put(route('frame-links.favorites.store', [$link->token, $frame->uuid]))->assertNotFound();

    expect($link->favoriteFrames()->count())->toBe(0);
});

it('hearts a frame, once, and takes the heart back', function () {
    $link = FrameLink::factory()->create();
    $frame = heartableFrame();
    $url = route('frame-links.favorites.store', [$link->token, $frame->uuid]);

    $this->from($link->publicUrl())->put($url)->assertRedirect($link->publicUrl());
    $this->put($url);

    expect($link->favoriteFrames()->pluck('frames.id')->all())->toBe([$frame->id]);

    $this->from($link->publicUrl())->delete($url)->assertRedirect($link->publicUrl());

    expect($link->favoriteFrames()->count())->toBe(0);
});

it('only hearts the frames the client may see', function () {
    $link = FrameLink::factory()->create();

    $this->put(route('frame-links.favorites.store', [$link->token, heartableFrame(['hidden_at' => now()])->uuid]))->assertNotFound();
    $this->put(route('frame-links.favorites.store', [$link->token, Frame::factory()->create()->uuid]))->assertNotFound();
    $this->put(route('frame-links.favorites.store', ['unknown', heartableFrame()->uuid]))->assertNotFound();

    expect($link->favoriteFrames()->count())->toBe(0);
});

it('keeps the hearts of each link apart', function () {
    $link = FrameLink::factory()->create();
    $frame = heartableFrame();
    FrameLink::factory()->create()->favoriteFrames()->attach($frame);

    $this->delete(route('frame-links.favorites.destroy', [$link->token, $frame->uuid]));

    expect(DB::table('frame_link_favorites')->count())->toBe(1);
});

it('sends the hearted frames in the order they were hearted', function () {
    $link = FrameLink::factory()->create();
    [$first, $second] = [heartableFrame(), heartableFrame()];
    $link->favoriteFrames()->attach($second, ['created_at' => now()->subMinute()]);
    $link->favoriteFrames()->attach($first, ['created_at' => now()]);

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page->where('favorites', [$second->uuid, $first->uuid]));
});

it('does not count the reload of the hearts as a visit', function () {
    $link = FrameLink::factory()->create();
    $link->favoriteFrames()->attach($frame = heartableFrame());

    $this->get($link->publicUrl())
        ->assertInertia(fn ($page) => $page->reloadOnly('favorites', fn ($reload) => $reload
            ->where('favorites', [$frame->uuid])
            ->missing('frames')));

    expect($link->fresh()->views)->toBe(1);
});

it('limits how fast hearts can be sent', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('throttle:frame-favorites');
})->with(['frame-links.favorites.store', 'frame-links.favorites.destroy']);
