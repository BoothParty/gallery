<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

/**
 * A PNG in one colour, with a band of another across the top when asked;
 * transparent where no colour is given.
 *
 * @param  array{int, int, int}|null  $fill
 * @param  array{int, int, int}|null  $band  Its colour, over the top ninth.
 */
function layerPng(int $width, int $height, ?array $fill, ?array $band = null): string
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, $fill === null ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, ...$fill));

    if ($band !== null) {
        imagefilledrectangle($image, 0, 0, $width - 1, intdiv($height, 9), imagecolorallocate($image, ...$band));
    }

    ob_start();
    imagepng($image);

    return ob_get_clean();
}

/**
 * A portrait frame whose one-photo variant has a red background, 1200 × 1800,
 * and, when asked, a transparent overlay with a blue band across the top. The
 * jobs its changes queue are held back: the tests run the job themselves.
 */
function framedForComposition(bool $withOverlay = true): Frame
{
    Queue::fake([ComposeFramePreviews::class]);
    $frame = Frame::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $page = function (int $position, string $png) use ($frame): FramePage {
        Storage::disk('s3')->put("frames/{$position}.png", $png);

        return FramePage::factory()->for($frame)->create(['position' => $position, 'image_path' => "frames/{$position}.png", 'transparent_image_path' => "frames/{$position}.png"]);
    };

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page(0, layerPng(1200, 1800, [220, 30, 30])));

    if ($withOverlay) {
        $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $page(1, layerPng(1200, 1800, null, [30, 30, 220])));
    }

    return $frame;
}

/**
 * The colour of a pixel of an image stored on S3, as [red, green, blue].
 *
 * @return array{int, int, int}
 */
function pixelOf(string $path, int $x, int $y): array
{
    $image = imagecreatefromstring(Storage::disk('s3')->get($path));
    $rgb = imagecolorat($image, $x, $y);

    return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
}

it('merges the background, the sample photo and the overlay, for the grid and the viewer', function () {
    $frame = framedForComposition();

    (new ComposeFramePreviews($frame))->handle();

    $frame->refresh();
    $preview = $frame->x1_preview_path;
    expect(getimagesizefromstring(Storage::disk('s3')->get($preview)))->toMatchArray([0 => 1067, 1 => 1600, 'mime' => 'image/webp'])
        ->and(getimagesizefromstring(Storage::disk('s3')->get($frame->x1_thumbnail_path)))->toMatchArray([0 => 400, 1 => 600, 'mime' => 'image/webp'])
        ->and($frame->x4_preview_path)->toBeNull()
        ->and($frame->x4_thumbnail_path)->toBeNull();

    // The band of the overlay lies over the sample photo…
    [$red, , $blue] = pixelOf($preview, 533, 100);
    expect($blue)->toBeGreaterThan(180)->and($red)->toBeLessThan(80);
    // …which lies over the background, showing where the photo is transparent.
    [$red, , $blue] = pixelOf($preview, 533, 1500);
    expect($red)->toBeGreaterThan(180)->and($blue)->toBeLessThan(80);
    expect(pixelOf($preview, 533, 800))->not->toBe(pixelOf($preview, 533, 1500));
});

it('leaves the images of an unchanged frame alone', function () {
    $frame = framedForComposition();
    (new ComposeFramePreviews($frame))->handle();
    $preview = $frame->refresh()->x1_preview_path;
    Storage::disk('s3')->put($preview, 'kept');

    (new ComposeFramePreviews($frame))->handle();

    expect($frame->refresh()->x1_preview_path)->toBe($preview)
        ->and(Storage::disk('s3')->get($preview))->toBe('kept');
});

it('replaces the images when a layer changes, and deletes the previous ones', function () {
    $frame = framedForComposition(withOverlay: false);
    (new ComposeFramePreviews($frame))->handle();
    $previous = $frame->refresh()->only(['x1_thumbnail_path', 'x1_preview_path']);

    Storage::disk('s3')->put('frames/1.png', layerPng(1200, 1800, null, [30, 30, 220]));
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, FramePage::factory()->for($frame)->create(['position' => 1, 'transparent_image_path' => 'frames/1.png']));
    (new ComposeFramePreviews($frame))->handle();

    expect($frame->refresh()->x1_preview_path)->not->toBe($previous['x1_preview_path']);
    Storage::disk('s3')->assertExists($frame->x1_preview_path);
    Storage::disk('s3')->assertMissing(array_values($previous));
});

it('drops the images of a variant that lost its background', function () {
    $frame = framedForComposition();
    (new ComposeFramePreviews($frame))->handle();
    $previous = $frame->refresh()->only(['x1_thumbnail_path', 'x1_preview_path']);

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, null);
    (new ComposeFramePreviews($frame))->handle();

    expect($frame->refresh()->x1_preview_path)->toBeNull()
        ->and($frame->x1_thumbnail_path)->toBeNull();
    Storage::disk('s3')->assertMissing(array_values($previous));
});

it('fails, keeping the current images, when S3 does not return a layer', function () {
    $frame = framedForComposition();
    Storage::disk('s3')->delete('frames/0.png');

    expect(fn () => (new ComposeFramePreviews($frame))->handle())->toThrow(RuntimeException::class)
        ->and($frame->refresh()->x1_preview_path)->toBeNull();
});

it('takes the images of a deleted frame with it', function () {
    $frame = framedForComposition();
    (new ComposeFramePreviews($frame))->handle();
    $paths = array_values($frame->refresh()->only(['x1_thumbnail_path', 'x1_preview_path']));

    $frame->delete();

    Storage::disk('s3')->assertMissing($paths);
});

it('composes again when a layer or the orientation changes, not for the rest', function (Closure $change, bool $composes) {
    Queue::fake([ComposeFramePreviews::class]);
    $frame = Frame::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $page = FramePage::factory()->for($frame)->downloaded('frames/p')->create();

    $change($frame, $page);

    $composes
        ? Queue::assertPushed(ComposeFramePreviews::class, fn ($job) => $job->frame->is($frame))
        : Queue::assertNotPushed(ComposeFramePreviews::class);
})->with([
    'a background' => [fn (Frame $frame, FramePage $page) => $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $page), true],
    'the orientation' => [fn (Frame $frame) => $frame->update(['orientation' => FrameOrientation::Landscape]), true],
    'the name' => [fn (Frame $frame) => $frame->update(['name' => 'Autre nom']), false],
    'a page it does not show' => [fn (Frame $frame, FramePage $page) => $page->update(['image_path' => 'frames/new.png']), false],
]);

it('composes again when a page the frame shows is exported again or lost', function (Closure $change) {
    Queue::fake([ComposeFramePreviews::class]);
    $frame = Frame::factory()->create();
    $page = FramePage::factory()->for($frame)->downloaded('frames/p')->create();
    // Quietly: a job queued here would keep the one under test out.
    $frame->forceFill([Frame::slotColumn(FrameLayer::Overlay, FrameVariant::Single) => $page->id])->saveQuietly();

    $change($page->fresh());

    Queue::assertPushed(ComposeFramePreviews::class, fn ($job) => $job->frame->is($frame));
})->with([
    'exported again' => [fn (FramePage $page) => $page->update(['transparent_image_path' => 'frames/p2-transparent.png'])],
    'lost' => [fn (FramePage $page) => $page->delete()],
]);

it('queues every frame from the command', function () {
    Queue::fake([ComposeFramePreviews::class]);
    Frame::factory()->count(2)->create();

    $this->artisan('frames:compose-previews')
        ->expectsOutput('2 frames queued.')
        ->assertSuccessful();

    Queue::assertPushed(ComposeFramePreviews::class, 2);
});
