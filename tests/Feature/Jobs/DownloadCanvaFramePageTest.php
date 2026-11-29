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
    $frame = Frame::factory()->create(['width' => 365, 'height' => 548]);
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 1067, 1600)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/1.png'))->handle();

    Storage::disk('s3')->assertExists("frames/{$frame->uuid}/0.png");
    expect($page->fresh()->image_path)->toBe("frames/{$frame->uuid}/0.png")
        ->and($frame->fresh()->width)->toBe(1067)
        ->and($frame->fresh()->height)->toBe(1600);
});

it('leaves the frame size alone for the other pages', function () {
    $frame = Frame::factory()->create(['width' => 1067, 'height' => 1600]);
    $page = FramePage::factory()->for($frame)->create(['position' => 3]);
    Http::fake(['x.test/*' => Http::response(UploadedFile::fake()->image('p.png', 400, 300)->getContent())]);

    (new DownloadCanvaFramePage($page, 'https://x.test/4.png'))->handle();

    Storage::disk('s3')->assertExists("frames/{$frame->uuid}/3.png");
    expect($frame->fresh()->width)->toBe(1067);
});

it('fails when the download fails, without touching the page', function () {
    $page = FramePage::factory()->create(['position' => 0]);
    Http::fake(['x.test/*' => Http::response('', 404)]);

    expect(fn () => (new DownloadCanvaFramePage($page, 'https://x.test/1.png'))->handle())->toThrow(Exception::class)
        ->and($page->fresh()->image_path)->toBeNull();
});
