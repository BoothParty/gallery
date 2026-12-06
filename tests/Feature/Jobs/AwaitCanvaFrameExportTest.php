<?php

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Jobs\AwaitCanvaFrameExport;
use App\Jobs\DownloadCanvaFramePage;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FramePage;
use App\Services\Canva;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Bus::fake([DownloadCanvaFramePage::class]);
});

/**
 * @param  list<string>  $urls
 * @return array<string, mixed>
 */
function exportDone(string $id, array $urls): array
{
    return ["api.canva.com/rest/v1/exports/{$id}" => Http::response(['job' => ['id' => $id, 'status' => 'success', 'urls' => $urls]])];
}

/**
 * The wait for the exports E1 (opaque) and E2 (transparent) of a frame.
 */
function awaitExports(Frame $frame, ?CarbonInterface $canvaUpdatedAt = null): AwaitCanvaFrameExport
{
    return (new AwaitCanvaFrameExport($frame, $canvaUpdatedAt ?? now(), ['opaque' => 'E1', 'transparent' => 'E2']))->withFakeQueueInteractions();
}

it('maps pages by position once both exports are done, keeping slots and dropping extra pages', function () {
    $frame = Frame::factory()->create();
    $first = FramePage::factory()->for($frame)->create(['position' => 0]);
    $third = FramePage::factory()->for($frame)->create(['position' => 2]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $first);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $third);
    $updatedAt = now()->subMinutes(5)->startOfSecond();
    Http::fake([
        ...exportDone('E1', ['https://x.test/1.png', 'https://x.test/2.png']),
        ...exportDone('E2', ['https://x.test/1t.png', 'https://x.test/2t.png']),
    ]);

    awaitExports($frame, $updatedAt)->handle(app(Canva::class));

    $frame->refresh();
    expect($frame->pages()->pluck('position')->all())->toBe([0, 1])
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull()
        ->and($frame->canva_synced_at->equalTo($updatedAt))->toBeTrue();
    Bus::assertDispatchedTimes(DownloadCanvaFramePage::class, 2);
    Bus::assertDispatched(DownloadCanvaFramePage::class, fn ($job) => $job->page->position === 1
        && $job->url === 'https://x.test/2.png'
        && $job->canvaUpdatedAt->equalTo($updatedAt)
        && $job->transparentUrl === 'https://x.test/2t.png');
});

it('deletes the images of the pages the design lost', function () {
    Storage::fake('s3');
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/0.png']);
    FramePage::factory()->for($frame)->create(['position' => 1, 'image_path' => 'frames/1.png', 'transparent_image_path' => 'frames/1t.png']);
    foreach (['frames/0.png', 'frames/1.png', 'frames/1t.png'] as $path) {
        Storage::disk('s3')->put($path, 'png');
    }
    Http::fake([...exportDone('E1', ['https://x.test/1.png']), ...exportDone('E2', ['https://x.test/1t.png'])]);

    awaitExports($frame)->handle(app(Canva::class));

    Storage::disk('s3')->assertExists('frames/0.png');
    Storage::disk('s3')->assertMissing(['frames/1.png', 'frames/1t.png']);
    expect($frame->pages()->count())->toBe(1);
});

it('records the Canva date it was queued with, not a newer one', function () {
    $startedWith = now()->subHour()->startOfSecond();
    $frame = Frame::factory()->create(['canva_updated_at' => now()->startOfSecond()]);
    Http::fake([...exportDone('E1', ['https://x.test/1.png']), ...exportDone('E2', ['https://x.test/1t.png'])]);

    awaitExports($frame, $startedWith)->handle(app(Canva::class));

    expect($frame->fresh()->canva_synced_at->equalTo($startedWith))->toBeTrue();
});

it('checks again ten seconds later while one of the two exports is still running', function () {
    $frame = Frame::factory()->create();
    Http::fake([
        ...exportDone('E1', ['https://x.test/1.png']),
        'api.canva.com/rest/v1/exports/E2' => Http::response(['job' => ['id' => 'E2', 'status' => 'in_progress']]),
    ]);

    $job = awaitExports($frame);
    $job->handle(app(Canva::class));

    $job->assertReleased(10);
    Bus::assertNotDispatched(DownloadCanvaFramePage::class);
    expect($frame->pages()->count())->toBe(0);
});

it('checks again a minute later when Canva rate limits the check', function () {
    Http::fake(['api.canva.com/rest/v1/exports/*' => Http::response([], 429)]);

    $job = awaitExports(Frame::factory()->create());
    $job->handle(app(Canva::class));

    $job->assertReleased(60);
});

it('fails, keeping canva_synced_at, when either export fails', function () {
    $frame = Frame::factory()->create(['canva_design_id' => 'DA', 'canva_synced_at' => null]);
    Http::fake([
        ...exportDone('E1', ['https://x.test/1.png']),
        'api.canva.com/rest/v1/exports/E2' => Http::response(['job' => ['id' => 'E2', 'status' => 'failed', 'error' => ['code' => 'internal_failure']]]),
    ]);

    $job = awaitExports($frame);
    $job->handle(app(Canva::class));

    $job->assertFailedWith(new RuntimeException('Canva could not export the design DA.'));
    expect($frame->fresh()->canva_synced_at)->toBeNull();
    Bus::assertNotDispatched(DownloadCanvaFramePage::class);
});

it('fails when the two exports disagree on the pages, the design having changed in between', function () {
    $frame = Frame::factory()->create(['canva_design_id' => 'DA', 'canva_synced_at' => null]);
    Http::fake([...exportDone('E1', ['https://x.test/1.png', 'https://x.test/2.png']), ...exportDone('E2', ['https://x.test/1t.png'])]);

    $job = awaitExports($frame);
    $job->handle(app(Canva::class));

    $job->assertFailedWith(new RuntimeException('The design DA changed while it was exported.'));
    expect($frame->fresh()->canva_synced_at)->toBeNull()
        ->and($frame->pages()->count())->toBe(0);
    Bus::assertNotDispatched(DownloadCanvaFramePage::class);
});

it('gives up after ten minutes of waiting, rate limited or not', function (int $status) {
    $frame = Frame::factory()->create(['canva_design_id' => 'DA']);
    Http::fake(['api.canva.com/rest/v1/exports/*' => Http::response(['job' => ['status' => 'in_progress']], $status)]);
    $job = awaitExports($frame);

    $this->travel(AwaitCanvaFrameExport::TIMEOUT)->minutes();
    $job->handle(app(Canva::class));

    $job->assertFailedWith(new RuntimeException('Canva took over 10 minutes to export the design DA.'));
    $job->assertNotReleased();
})->with([200, 429]);

it('stops quietly when Canva is disconnected', function () {
    CanvaConnection::query()->delete();
    Http::fake();

    $job = awaitExports(Frame::factory()->create());
    $job->handle(app(Canva::class));

    $job->assertNotReleased();
    $job->assertNotFailed();
    Http::assertNothingSent();
});

it('lets the worker retry until a few minutes past the timeout, and never holds its lock longer than an hour', function () {
    $job = new AwaitCanvaFrameExport(Frame::factory()->create(), now(), ['opaque' => 'E1', 'transparent' => 'E2']);

    expect($job->retryUntil()->equalTo($job->startedAt->copy()->addMinutes(AwaitCanvaFrameExport::TIMEOUT + 5)))->toBeTrue()
        ->and($job->uniqueFor)->toBe(3600)
        ->and($job->maxExceptions)->toBe(3);
});
