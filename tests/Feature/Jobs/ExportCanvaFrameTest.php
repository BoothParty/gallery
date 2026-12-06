<?php

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Jobs\DownloadCanvaFramePage;
use App\Jobs\ExportCanvaFrame;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FramePage;
use App\Services\Canva;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Bus::fake([DownloadCanvaFramePage::class, ExportCanvaFrame::class]);
});

it('starts a portrait export and waits for Canva by dispatching itself again', function () {
    $frame = Frame::factory()->create(['canva_design_id' => 'DA', 'width' => 365, 'height' => 548]);
    Http::fake([
        'api.canva.com/rest/v1/exports' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
        'api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
    ]);

    (new ExportCanvaFrame($frame, now()))->handle(app(Canva::class));

    Bus::assertDispatched(ExportCanvaFrame::class, fn ($job) => $job->exportId === 'E1' && $job->startedAt !== null);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports'
        && $request['design_id'] === 'DA'
        && $request['format'] === ['type' => 'png', 'height' => 1600]);
});

it('exports a landscape design on its width', function () {
    $frame = Frame::factory()->landscape()->create();
    Http::fake([
        'api.canva.com/rest/v1/exports' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
        'api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
    ]);

    (new ExportCanvaFrame($frame, now()))->handle(app(Canva::class));

    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports'
        && $request['format'] === ['type' => 'png', 'width' => 1600]);
});

it('maps pages by position on success, keeping slots and dropping extra pages', function () {
    $frame = Frame::factory()->create();
    $first = FramePage::factory()->for($frame)->create(['position' => 0]);
    $third = FramePage::factory()->for($frame)->create(['position' => 2]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $first);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $third);
    $updatedAt = now()->subMinutes(5)->startOfSecond();
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'success', 'urls' => ['https://x.test/1.png', 'https://x.test/2.png']]])]);

    (new ExportCanvaFrame($frame, $updatedAt, 'E1', now()))->handle(app(Canva::class));

    $frame->refresh();
    expect($frame->pages()->pluck('position')->all())->toBe([0, 1])
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull()
        ->and($frame->canva_synced_at->equalTo($updatedAt))->toBeTrue();
    Bus::assertDispatchedTimes(DownloadCanvaFramePage::class, 2);
    Bus::assertDispatched(DownloadCanvaFramePage::class, fn ($job) => $job->page->position === 1
        && $job->url === 'https://x.test/2.png'
        && $job->canvaUpdatedAt->equalTo($updatedAt));
});

it('deletes the images of the pages the design lost', function () {
    Storage::fake('s3');
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/0.png']);
    FramePage::factory()->for($frame)->create(['position' => 1, 'image_path' => 'frames/1.png']);
    Storage::disk('s3')->put('frames/0.png', 'kept');
    Storage::disk('s3')->put('frames/1.png', 'gone');
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'success', 'urls' => ['https://x.test/1.png']]])]);

    (new ExportCanvaFrame($frame, now(), 'E1', now()))->handle(app(Canva::class));

    Storage::disk('s3')->assertExists('frames/0.png');
    Storage::disk('s3')->assertMissing('frames/1.png');
    expect($frame->pages()->count())->toBe(1);
});

it('records the Canva date it was started with, not a newer one', function () {
    $startedWith = now()->subHour()->startOfSecond();
    $frame = Frame::factory()->create(['canva_updated_at' => now()->startOfSecond()]);
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'success', 'urls' => ['https://x.test/1.png']]])]);

    (new ExportCanvaFrame($frame, $startedWith, 'E1', now()))->handle(app(Canva::class));

    expect($frame->fresh()->canva_synced_at->equalTo($startedWith))->toBeTrue();
});

it('keeps canva_synced_at when the export fails', function () {
    $frame = Frame::factory()->create(['canva_synced_at' => null]);
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'failed', 'error' => ['code' => 'internal_failure']]])]);

    $job = (new ExportCanvaFrame($frame, now(), 'E1', now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertFailed();
    expect($frame->fresh()->canva_synced_at)->toBeNull();
    Bus::assertNotDispatched(DownloadCanvaFramePage::class);
});

it('gives up after ten minutes of waiting', function () {
    $frame = Frame::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports/E1' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']])]);

    $job = (new ExportCanvaFrame($frame, now(), 'E1', now()->subMinutes(11)))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertFailed();
    Bus::assertNotDispatched(ExportCanvaFrame::class);
});

it('comes back later, without using up an attempt, when Canva rate limits the export', function () {
    $frame = Frame::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports' => Http::response([], 429)]);

    $job = (new ExportCanvaFrame($frame, now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertNotReleased();
    Bus::assertDispatched(ExportCanvaFrame::class, fn ($next) => $next->exportId === null && $next->frame->is($frame));
});

it('keeps the export id and waits when Canva rate limits the status check', function () {
    $frame = Frame::factory()->create();
    Http::fake([
        'api.canva.com/rest/v1/exports' => Http::response(['job' => ['id' => 'E1', 'status' => 'in_progress']]),
        'api.canva.com/rest/v1/exports/E1' => Http::response([], 429),
    ]);

    $job = (new ExportCanvaFrame($frame, now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertNotReleased();
    Bus::assertDispatched(ExportCanvaFrame::class, fn ($next) => $next->exportId === 'E1');
});

it('holds its unique lock for an hour at most', function () {
    expect((new ExportCanvaFrame(Frame::factory()->create(), now()))->uniqueFor)->toBe(3600);
});
