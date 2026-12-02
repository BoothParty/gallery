<?php

use App\Jobs\AwaitCanvaFrameExport;
use App\Jobs\ExportCanvaFrame;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Services\Canva;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Bus::fake([AwaitCanvaFrameExport::class]);
});

/**
 * Canva's answer to the two export requests, opaque then transparent.
 *
 * @return array<string, mixed>
 */
function bothExportsStarted(): array
{
    return ['api.canva.com/rest/v1/exports' => Http::sequence()
        ->push(['job' => ['id' => 'E1', 'status' => 'in_progress']])
        ->push(['job' => ['id' => 'E2', 'status' => 'in_progress']])];
}

it('starts an opaque and a transparent export, then leaves the wait to another job', function () {
    $frame = Frame::factory()->create(['canva_design_id' => 'DA', 'width' => 365, 'height' => 548]);
    $updatedAt = now()->subMinutes(5)->startOfSecond();
    Http::fake(bothExportsStarted());

    (new ExportCanvaFrame($frame, $updatedAt))->handle(app(Canva::class));

    Bus::assertDispatched(AwaitCanvaFrameExport::class, fn ($job) => $job->frame->is($frame)
        && $job->canvaUpdatedAt->equalTo($updatedAt)
        && $job->exportIds === ['opaque' => 'E1', 'transparent' => 'E2']);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports'
        && $request['design_id'] === 'DA'
        && $request['format'] === ['type' => 'png', 'height' => 1600]);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports'
        && $request['format'] === ['type' => 'png', 'height' => 1600, 'transparent_background' => true]);
});

it('exports a landscape design on its width', function () {
    $frame = Frame::factory()->landscape()->create();
    Http::fake(bothExportsStarted());

    (new ExportCanvaFrame($frame, now()))->handle(app(Canva::class));

    Http::assertSent(fn ($request) => $request->url() === 'https://api.canva.com/rest/v1/exports'
        && $request['format'] === ['type' => 'png', 'width' => 1600, 'transparent_background' => true]);
});

it('comes back a minute later when Canva rate limits the export', function () {
    $frame = Frame::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports' => Http::response([], 429)]);

    $job = (new ExportCanvaFrame($frame, now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertReleased(60);
    Bus::assertNotDispatched(AwaitCanvaFrameExport::class);
});

it('starts both exports again when Canva rate limits the second one', function () {
    $frame = Frame::factory()->create();
    Http::fake(['api.canva.com/rest/v1/exports' => Http::sequence()
        ->push(['job' => ['id' => 'E1', 'status' => 'in_progress']])
        ->push([], 429)]);

    $job = (new ExportCanvaFrame($frame, now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertReleased(60);
    Http::assertSentCount(2);
    Bus::assertNotDispatched(AwaitCanvaFrameExport::class);
});

it('stops quietly when Canva is disconnected', function () {
    CanvaConnection::query()->delete();
    Http::fake();

    $job = (new ExportCanvaFrame(Frame::factory()->create(), now()))->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertNotReleased();
    $job->assertNotFailed();
    Http::assertNothingSent();
    Bus::assertNotDispatched(AwaitCanvaFrameExport::class);
});

it('keeps retrying a rate limited export for an hour, and never holds its lock longer', function () {
    $job = new ExportCanvaFrame(Frame::factory()->create(), now());

    expect($job->retryUntil()->between(now()->addMinutes(59), now()->addMinutes(61)))->toBeTrue()
        ->and($job->uniqueFor)->toBe(3600)
        ->and($job->maxExceptions)->toBe(3);
});
