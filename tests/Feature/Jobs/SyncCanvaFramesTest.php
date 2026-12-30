<?php

use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Jobs\ExportCanvaFrame;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Services\Canva;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.canva.client_id' => 'OC-test', 'services.canva.folder_id' => 'F1', 'services.canva.max_pending' => 2]);
    CanvaConnection::factory()->create();
    Bus::fake([ExportCanvaFrame::class]);
});

/**
 * One design as the Canva folder listing returns it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function canvaDesign(string $id, int $updatedAt, array $overrides = []): array
{
    return ['type' => 'design', 'design' => array_replace([
        'id' => $id,
        'title' => "12-12-26_{$id}",
        'urls' => ['edit_url' => "https://www.canva.com/d/{$id}"],
        'thumbnail' => ['width' => 365, 'height' => 548],
        'updated_at' => $updatedAt,
        'page_count' => 2,
    ], $overrides)];
}

function fakeCanvaFolder(array $items): void
{
    Http::fake(['api.canva.com/rest/v1/folders/*' => Http::response(['items' => $items])]);
}

it('imports new designs as pending, up to the cap', function () {
    fakeCanvaFolder([canvaDesign('DA', 300), canvaDesign('DB', 200, ['thumbnail' => ['width' => 548, 'height' => 365]]), canvaDesign('DC', 100)]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    $first = Frame::firstWhere('canva_design_id', 'DA');

    expect(Frame::pluck('canva_design_id')->sort()->values()->all())->toBe(['DA', 'DB'])
        ->and($first->name)->toBe('12-12-26_DA')
        ->and($first->canva_title)->toBe('12-12-26_DA')
        ->and($first->canva_edit_url)->toBe('https://www.canva.com/d/DA')
        ->and($first->canva_updated_at->timestamp)->toBe(300)
        ->and($first->status)->toBe(FrameStatus::Pending)
        ->and($first->orientation)->toBe(FrameOrientation::Portrait)
        ->and($first->categories)->toBeEmpty()
        ->and($first->color)->toBeNull()
        ->and($first->theme)->toBeNull()
        ->and(Frame::firstWhere('canva_design_id', 'DB')->orientation)->toBe(FrameOrientation::Landscape)
        ->and(CanvaConnection::current()->last_synced_at)->not->toBeNull();
    Bus::assertDispatchedTimes(ExportCanvaFrame::class, 2);
});

it('still sends a modified published frame back to review once the cap is reached', function () {
    $day = now()->subDay()->startOfSecond();
    Frame::factory()->count(2)->create();
    $published = Frame::factory()->withPages()->published()->create([
        'canva_design_id' => 'DP', 'canva_updated_at' => $day, 'canva_synced_at' => $day,
    ]);
    fakeCanvaFolder([canvaDesign('DNEW', now()->timestamp), canvaDesign('DP', now()->timestamp, ['title' => 'Renamed'])]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::where('canva_design_id', 'DNEW')->exists())->toBeFalse()
        ->and($published->fresh()->status)->toBe(FrameStatus::Pending)
        ->and($published->fresh()->canva_title)->toBe('Renamed')
        ->and($published->fresh()->canva_updated_at->timestamp)->toBe(now()->timestamp);
    Bus::assertDispatched(ExportCanvaFrame::class, fn ($job) => $job->frame->is($published)
        && $job->canvaUpdatedAt->timestamp === now()->timestamp);
});

it('leaves ignored and unchanged frames alone', function () {
    $day = now()->subDay()->startOfSecond();
    Frame::factory()->ignored()->create(['canva_design_id' => 'DI', 'canva_updated_at' => $day->copy()->subYear(), 'canva_synced_at' => $day->copy()->subYear()]);
    Frame::factory()->published()->create(['canva_design_id' => 'DU', 'canva_updated_at' => $day, 'canva_synced_at' => $day]);
    fakeCanvaFolder([canvaDesign('DI', now()->timestamp), canvaDesign('DU', $day->timestamp)]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    Bus::assertNotDispatched(ExportCanvaFrame::class);
    expect(Frame::firstWhere('canva_design_id', 'DU')->status)->toBe(FrameStatus::Published);
});

it('renews the edit link of an unchanged design once it is a week old, without exporting it', function () {
    $day = now()->subMonth()->startOfSecond();
    $unchanged = ['canva_updated_at' => $day, 'canva_synced_at' => $day, 'canva_edit_url' => 'https://www.canva.com/d/previous'];
    $old = Frame::factory()->published()->create([...$unchanged, 'canva_design_id' => 'DO', 'updated_at' => now()->subDays(8)]);
    $recent = Frame::factory()->published()->create([...$unchanged, 'canva_design_id' => 'DR', 'updated_at' => now()->subDays(6)]);
    fakeCanvaFolder([canvaDesign('DO', $day->timestamp), canvaDesign('DR', $day->timestamp)]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    Bus::assertNotDispatched(ExportCanvaFrame::class);
    expect($old->fresh()->canva_edit_url)->toBe('https://www.canva.com/d/DO')
        ->and($old->fresh()->status)->toBe(FrameStatus::Published)
        ->and($recent->fresh()->canva_edit_url)->toBe('https://www.canva.com/d/previous');
});

it('follows a design on every frame that shares it', function () {
    $day = now()->subDay()->startOfSecond();
    [$first, $second] = Frame::factory()->count(2)->published()->create(['canva_design_id' => 'DS', 'canva_updated_at' => $day, 'canva_synced_at' => $day]);
    fakeCanvaFolder([canvaDesign('DS', now()->timestamp, ['title' => 'Renamed'])]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    Bus::assertDispatchedTimes(ExportCanvaFrame::class, 2);
    expect([$first->fresh()->canva_title, $second->fresh()->canva_title])->toBe(['Renamed', 'Renamed'])
        ->and([$first->fresh()->status, $second->fresh()->status])->toBe([FrameStatus::Pending, FrameStatus::Pending])
        ->and(Frame::count())->toBe(2);
});

it('exports again a frame whose export never succeeded', function () {
    $frame = Frame::factory()->create(['canva_design_id' => 'DX', 'canva_updated_at' => now()->subDay(), 'canva_synced_at' => null]);
    fakeCanvaFolder([canvaDesign('DX', now()->subDay()->timestamp)]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    Bus::assertDispatched(ExportCanvaFrame::class, fn ($job) => $job->frame->is($frame));
});

it('does nothing without a connection, and clears the syncing flag', function () {
    CanvaConnection::query()->delete();
    Cache::put(SyncCanvaFrames::FLAG, true, 600);
    Http::fake();

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::count())->toBe(0)
        ->and(Cache::has(SyncCanvaFrames::FLAG))->toBeFalse();
    Http::assertNothingSent();
});

it('comes back later when Canva rate limits the folder listing', function () {
    Http::fake(['api.canva.com/rest/v1/folders/*' => Http::response([], 429)]);

    $job = (new SyncCanvaFrames)->withFakeQueueInteractions();
    $job->handle(app(Canva::class));

    $job->assertReleased(60);
    expect(CanvaConnection::count())->toBe(1)
        ->and(Cache::has(SyncCanvaFrames::FLAG))->toBeTrue();
});

it('imports and refreshes a design Canva lists without a title', function () {
    $day = now()->subDay()->startOfSecond();
    $known = Frame::factory()->create(['canva_design_id' => 'DK', 'canva_updated_at' => $day, 'canva_synced_at' => $day]);
    $untitled = function (string $id): array {
        $item = canvaDesign($id, now()->timestamp);
        unset($item['design']['title']);

        return $item;
    };
    fakeCanvaFolder([$untitled('DNEW'), $untitled('DK')]);

    (new SyncCanvaFrames)->handle(app(Canva::class));

    expect(Frame::firstWhere('canva_design_id', 'DNEW')->name)->toBe('Untitled design')
        ->and($known->fresh()->canva_title)->toBe('Untitled design');
    Bus::assertDispatchedTimes(ExportCanvaFrame::class, 2);
});

it('keeps retrying a rate limited sync for an hour, and never holds its lock longer', function () {
    $job = new SyncCanvaFrames;

    expect($job->retryUntil()->between(now()->addMinutes(59), now()->addMinutes(61)))->toBeTrue()
        ->and($job->uniqueFor)->toBe(3600)
        ->and($job->maxExceptions)->toBe(3);
});
