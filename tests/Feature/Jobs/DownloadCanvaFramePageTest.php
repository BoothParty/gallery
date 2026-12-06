<?php

use App\Jobs\DownloadCanvaFramePage;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

it('stores the page image and takes the frame size from the first page', function () {
    $frame = Frame::factory()->create(['width' => 365, 'height' => 548, 'canva_synced_at' => now()->subMinute()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 1067, 1600)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $frame->canva_synced_at, 'https://x.test/1t.png'))->handle();

    $path = "frames/{$frame->uuid}/0-{$frame->canva_synced_at->timestamp}.png";
    Storage::disk('s3')->assertExists($path);
    expect($page->fresh()->image_path)->toBe($path)
        ->and($frame->fresh()->width)->toBe(1067)
        ->and($frame->fresh()->height)->toBe(1600);
});

it('leaves the frame size alone for the other pages', function () {
    $frame = Frame::factory()->create(['width' => 1067, 'height' => 1600, 'canva_synced_at' => now()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 3]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 400, 300)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/4.png', $frame->canva_synced_at, 'https://x.test/4t.png'))->handle();

    Storage::disk('s3')->assertExists("frames/{$frame->uuid}/3-{$frame->canva_synced_at->timestamp}.png");
    expect($frame->fresh()->width)->toBe(1067);
});

it('fails when the download fails, without touching the page', function () {
    $page = FramePage::factory()->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response('', 404)]);

    expect(fn () => (new DownloadCanvaFramePage($page, 'https://x.test/1.png', now(), 'https://x.test/1t.png'))->handle())->toThrow(Exception::class)
        ->and($page->fresh()->image_path)->toBeNull();
});

it('leaves the frame to export again once its download gives up', function () {
    $export = now()->subMinute()->startOfSecond();
    $frame = Frame::factory()->create(['canva_synced_at' => $export]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $export, 'https://x.test/1t.png'))->failed(new Exception);

    expect($frame->fresh()->canva_synced_at)->toBeNull();
});

it('leaves a newer export alone when an older download gives up', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()->startOfSecond()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', now()->subHour(), 'https://x.test/1t.png'))->failed(new Exception);

    expect($frame->fresh()->canva_synced_at)->not->toBeNull();
});

it('stores each export under a new name and deletes the previous image', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    Storage::disk('s3')->put("frames/{$frame->uuid}/0-1.png", 'old');
    $page = FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => "frames/{$frame->uuid}/0-1.png"]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $frame->canva_synced_at, 'https://x.test/1t.png'))->handle();

    Storage::disk('s3')->assertMissing("frames/{$frame->uuid}/0-1.png");
    expect($page->fresh()->image_path)->not->toBe("frames/{$frame->uuid}/0-1.png");
    Storage::disk('s3')->assertExists($page->fresh()->image_path);
});

it('fails instead of pointing at a file S3 did not store', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent())]);
    Storage::shouldReceive('disk->put')->andReturn(false);

    expect(fn () => (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $frame->canva_synced_at, 'https://x.test/1t.png'))->handle())->toThrow(RuntimeException::class)
        ->and($page->fresh()->image_path)->toBeNull();
});

it('names the image after the export that queued it, not after the latest one', function () {
    $exportedAt = now()->subMinute()->startOfSecond();
    $frame = Frame::factory()->create(['canva_synced_at' => $exportedAt]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $exportedAt, 'https://x.test/1t.png'))->handle();

    expect($page->fresh()->image_path)->toBe("frames/{$frame->uuid}/0-{$exportedAt->timestamp}.png");
});

it('drops an older export that runs after a newer one', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()->startOfSecond()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/new.png']);
    Http::fake();

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', now()->subHour(), 'https://x.test/1t.png'))->handle();

    expect($page->fresh()->image_path)->toBe('frames/new.png');
    Http::assertNothingSent();
});

it('is dropped, not failed, once its page is gone', function () {
    expect((new ReflectionClass(DownloadCanvaFramePage::class))->getProperty('deleteWhenMissingModels')->getDefaultValue())->toBeTrue();
});

it('stores the transparent version beside the normal one', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    Storage::disk('s3')->put("frames/{$frame->uuid}/2-1-transparent.png", 'old');
    $page = FramePage::factory()->for($frame)->create(['position' => 2, 'transparent_image_path' => "frames/{$frame->uuid}/2-1-transparent.png"]);
    $transparent = UploadedFile::fake()->image('t.png', 10, 15)->getContent();
    Http::fake([
        'x.test/3.png' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent()),
        'x.test/3t.png' => Http::response($transparent),
    ]);

    (new DownloadCanvaFramePage($page, 'https://x.test/3.png', $frame->canva_synced_at, 'https://x.test/3t.png'))->handle();

    $path = "frames/{$frame->uuid}/2-{$frame->canva_synced_at->timestamp}-transparent.png";
    expect($page->fresh()->transparent_image_path)->toBe($path)
        ->and(Storage::disk('s3')->get($path))->toBe($transparent);
    Storage::disk('s3')->assertMissing("frames/{$frame->uuid}/2-1-transparent.png");
    Storage::disk('s3')->assertExists($page->fresh()->image_path);
});

it('touches nothing when the transparent download fails', function () {
    $page = FramePage::factory()->create(['position' => 0]);
    Http::fake([
        'x.test/1.png' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent()),
        'x.test/1t.png' => Http::response('', 500),
    ]);

    expect(fn () => (new DownloadCanvaFramePage($page, 'https://x.test/1.png', now(), 'https://x.test/1t.png'))->handle())->toThrow(Exception::class)
        ->and($page->fresh()->image_path)->toBeNull()
        ->and($page->fresh()->transparent_image_path)->toBeNull();
});

/**
 * A PNG whose left half is fully transparent.
 */
function halfTransparentPng(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, imagecolorallocate($image, 200, 30, 30));
    ob_start();
    imagepng($image);

    return ob_get_clean();
}

it('stores a WebP thumbnail of each version, transparency kept', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 1]);
    Http::fake([
        'x.test/2.png' => Http::response(UploadedFile::fake()->image('p.png', 1067, 1600)->getContent()),
        'x.test/2t.png' => Http::response(halfTransparentPng(1600, 1067)),
    ]);

    (new DownloadCanvaFramePage($page, 'https://x.test/2.png', $frame->canva_synced_at, 'https://x.test/2t.png'))->handle();

    $name = "frames/{$frame->uuid}/1-{$frame->canva_synced_at->timestamp}";
    $page->refresh();
    expect($page->thumbnail_path)->toBe("{$name}-thumb.webp")
        ->and($page->transparent_thumbnail_path)->toBe("{$name}-transparent-thumb.webp")
        ->and(getimagesizefromstring(Storage::disk('s3')->get($page->thumbnail_path)))
        ->toMatchArray([0 => 267, 1 => 400, 'mime' => 'image/webp']);

    $transparent = Storage::disk('s3')->get($page->transparent_thumbnail_path);
    expect(getimagesizefromstring($transparent))->toMatchArray([0 => 400, 1 => 267, 'mime' => 'image/webp']);

    $thumbnail = imagecreatefromstring($transparent);
    expect((imagecolorat($thumbnail, 10, 130) >> 24) & 0x7F)->toBe(127)
        ->and((imagecolorat($thumbnail, 390, 130) >> 24) & 0x7F)->toBe(0);
});

it('leaves a small page its size in the thumbnail', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    $page = FramePage::factory()->for($frame)->create(['position' => 1]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 100, 150)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/2.png', $frame->canva_synced_at, 'https://x.test/2t.png'))->handle();

    expect(getimagesizefromstring(Storage::disk('s3')->get($page->fresh()->thumbnail_path)))
        ->toMatchArray([0 => 100, 1 => 150]);
});

it('deletes the thumbnails of the previous export', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => now()]);
    $previous = ["frames/{$frame->uuid}/0-1-thumb.webp", "frames/{$frame->uuid}/0-1-transparent-thumb.webp"];
    Storage::disk('s3')->put($previous[0], 'old');
    Storage::disk('s3')->put($previous[1], 'old');
    $page = FramePage::factory()->for($frame)->create(['position' => 0, 'thumbnail_path' => $previous[0], 'transparent_thumbnail_path' => $previous[1]]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png', $frame->canva_synced_at, 'https://x.test/1t.png'))->handle();

    Storage::disk('s3')->assertMissing($previous);
    Storage::disk('s3')->assertExists([$page->fresh()->thumbnail_path, $page->fresh()->transparent_thumbnail_path]);
});

it('touches nothing when a version is not an image', function () {
    $page = FramePage::factory()->create(['position' => 0]);
    Http::fake([
        'x.test/1.png' => Http::response(UploadedFile::fake()->image('p.png', 10, 15)->getContent()),
        'x.test/1t.png' => Http::response('not a png'),
    ]);

    expect(fn () => (new DownloadCanvaFramePage($page, 'https://x.test/1.png', now(), 'https://x.test/1t.png'))->handle())->toThrow(Exception::class)
        ->and($page->fresh()->image_path)->toBeNull()
        ->and($page->fresh()->thumbnail_path)->toBeNull();
    expect(Storage::disk('s3')->allFiles())->toBe([]);
});
