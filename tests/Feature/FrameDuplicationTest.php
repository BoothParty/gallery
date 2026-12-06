<?php

use App\Enums\FrameLayer;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Jobs\ExportCanvaFrame;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FramePage;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake([ComposeFramePreviews::class, ExportCanvaFrame::class]);
    Storage::fake('s3');
    config(['services.canva.client_id' => 'OC-test', 'services.canva.client_secret' => 'secret', 'services.canva.folder_id' => 'F1']);
});

/**
 * A published frame on design DSRC: three downloaded pages, the first as both
 * backgrounds, the third as the one-photo overlay.
 *
 * @return array{Frame, list<FramePage>}
 */
function frameToDuplicate(): array
{
    $frame = Frame::factory()->published()->withCategories('Wedding', 'Party')->create(['name' => 'Eucalyptus', 'canva_design_id' => 'DSRC', 'canva_synced_at' => now()->subHour()]);
    $pages = collect(range(0, 2))->map(function (int $position) use ($frame) {
        $name = "frames/{$frame->uuid}/{$position}-100";
        Storage::disk('s3')->put("{$name}.png", "page {$position}");
        Storage::disk('s3')->put("{$name}-thumb.webp", "thumb {$position}");

        return FramePage::factory()->for($frame)->create(['position' => $position, 'image_path' => "{$name}.png", 'thumbnail_path' => "{$name}-thumb.webp"]);
    })->all();
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $pages[0]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $pages[0]);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $pages[2]);

    return [$frame->refresh(), $pages];
}

it('copies a frame on the same design for review, with its own images and no page in a slot', function () {
    [$frame] = frameToDuplicate();

    $this->post(route('admin.frames.duplicate', $frame), ['with_canva' => false])
        ->assertRedirect(route('admin.frames.index'));

    $copy = Frame::query()->whereKeyNot($frame->id)->sole();
    $thumbnails = $copy->pages->pluck('thumbnail_path')->all();

    expect($copy->name)->toBe('Eucalyptus (copy)')
        ->and($copy->status)->toBe(FrameStatus::Pending)
        ->and($copy->published_at)->toBeNull()
        ->and($copy->canva_design_id)->toBe('DSRC')
        ->and($copy->canva_synced_at->timestamp)->toBe($frame->canva_synced_at->timestamp)
        ->and($copy->categories->pluck('label')->all())->toBe($frame->categories->pluck('label')->all())
        ->and($copy->colors->modelKeys())->toBe($frame->colors->modelKeys())
        ->and($copy->themes->modelKeys())->toBe($frame->themes->modelKeys())
        ->and($copy->missingVariants())->toBe(FrameVariant::cases())
        ->and($copy->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBeNull()
        ->and($copy->pages->pluck('position')->all())->toBe([0, 1, 2])
        ->and($thumbnails)->toBe(["frames/{$copy->uuid}/0-100-thumb.webp", "frames/{$copy->uuid}/1-100-thumb.webp", "frames/{$copy->uuid}/2-100-thumb.webp"])
        ->and($frame->refresh()->status)->toBe(FrameStatus::Published)
        ->and($frame->pages)->toHaveCount(3);
    expect(Storage::disk('s3')->get($thumbnails[2]))->toBe('thumb 2');
    Queue::assertNotPushed(ExportCanvaFrame::class);
    Queue::assertNotPushed(ComposeFramePreviews::class, fn (ComposeFramePreviews $job) => $job->frame->is($copy));
});

it('keeps the copy’s images when the original frame is deleted', function () {
    [$frame] = frameToDuplicate();
    $this->post(route('admin.frames.duplicate', $frame), ['with_canva' => false]);
    $copy = Frame::query()->whereKeyNot($frame->id)->sole();

    $frame->delete();

    Storage::disk('s3')->assertExists($copy->pages->pluck('image_path')->all());
});

it('copies the design in Canva into the frames folder, with blank pages in the same slots, and exports it', function () {
    CanvaConnection::factory()->create();
    [$frame, $pages] = frameToDuplicate();
    Http::fake([
        'api.canva.com/rest/v1/designs' => Http::response(['design' => [
            'id' => 'DCOPY',
            'title' => 'Copy of 12-12-26_Amblot',
            'urls' => ['edit_url' => 'https://www.canva.com/d/DCOPY'],
            'updated_at' => 1_700_000_000,
        ]]),
        'api.canva.com/rest/v1/folders/move' => Http::response(status: 204),
    ]);

    $this->post(route('admin.frames.duplicate', $frame), ['with_canva' => true])
        ->assertRedirect(route('admin.frames.index'))
        ->assertSessionHasNoErrors();

    $copy = Frame::query()->whereKeyNot($frame->id)->sole();

    expect($copy->canva_design_id)->toBe('DCOPY')
        ->and($copy->canva_title)->toBe('Copy of 12-12-26_Amblot')
        ->and($copy->canva_edit_url)->toBe('https://www.canva.com/d/DCOPY')
        ->and($copy->canva_updated_at->timestamp)->toBe(1_700_000_000)
        ->and($copy->canva_synced_at)->toBeNull()
        ->and($copy->name)->toBe('Eucalyptus (copy)')
        ->and($copy->status)->toBe(FrameStatus::Pending)
        ->and($copy->pages->pluck('position')->all())->toBe([0, 1, 2])
        ->and($copy->pages->pluck('image_path')->filter()->all())->toBe([])
        ->and($copy->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($copy->pages[0]->id)
        ->and($copy->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($copy->pages[0]->id)
        ->and($copy->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBe($copy->pages[2]->id)
        ->and($copy->pageIdFor(FrameLayer::Overlay, FrameVariant::Quad))->toBeNull()
        ->and($copy->categories->modelKeys())->toBe($frame->categories->modelKeys());
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.canva.com/rest/v1/designs' && $request->data() === ['type' => 'design', 'design_id' => 'DSRC']);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/folders/move') && $request->data() === ['to_folder_id' => 'F1', 'item_id' => 'DCOPY']);
    Queue::assertPushed(ExportCanvaFrame::class, fn (ExportCanvaFrame $job) => $job->frame->is($copy) && $job->canvaUpdatedAt->timestamp === 1_700_000_000);
    Queue::assertNotPushed(ComposeFramePreviews::class, fn (ComposeFramePreviews $job) => $job->frame->is($copy));
});

it('asks to reconnect Canva when it refuses the copy, and copies nothing', function () {
    CanvaConnection::factory()->create();
    [$frame] = frameToDuplicate();
    Http::fake(['api.canva.com/rest/v1/designs' => Http::response(['code' => 'permission_denied'], 403)]);

    $this->from(route('admin.frames.index'))
        ->post(route('admin.frames.duplicate', $frame), ['with_canva' => true])
        ->assertSessionHasErrors(['frame' => 'Canva refused the copy: reconnect Canva to allow it.']);

    expect(Frame::query()->count())->toBe(1);
});

it('refuses a copy in Canva while Canva is not connected', function () {
    [$frame] = frameToDuplicate();

    $this->post(route('admin.frames.duplicate', $frame), ['with_canva' => true])->assertConflict();

    expect(Frame::query()->count())->toBe(1);
});

it('tells the screen which frame to open', function () {
    [$frame] = frameToDuplicate();

    $this->post(route('admin.frames.duplicate', $frame), ['with_canva' => false])
        ->assertSessionHas('inertia.flash_data.frame_duplicated', Frame::query()->whereKeyNot($frame->id)->sole()->uuid);
});
