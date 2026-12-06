<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FrameCategory;
use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Exceptions\FrameNotPublishable;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkUpdateFramesRequest;
use App\Http\Requests\UpdateFrameRequest;
use App\Http\Resources\FrameResource;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Services\AdminDashboardDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FrameController extends Controller
{
    /**
     * Every frame at once, whatever its status: the page splits them into
     * its tabs, and the library stays in the tens.
     */
    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/frames/index', [
            ...$adminDashboardDataService->sidebarData(),
            'frames' => FrameResource::collection(
                Frame::query()->with('pages')->latest()->latest('id')->get()
            )->resolve(),
            'canva' => $this->canvaState(),
            'samplePhotos' => array_map(
                fn (array $variants): array => array_map(asset(...), $variants),
                config('frames.sample_photos'),
            ),
        ]);
    }

    /**
     * Saves one change made on the screen. Two changes of the same frame wait
     * for each other rather than overwrite each other. Page slots go through
     * `assignPage()`, so a page never stays in both layers.
     */
    public function update(UpdateFrameRequest $request, Frame $frame): RedirectResponse
    {
        $this->keepingPublishable(fn () => DB::transaction(function () use ($request, $frame) {
            $frame = $frame->newQuery()->lockForUpdate()->findOrFail($frame->id);

            $frame->update($request->safe()->only(['name', 'orientation']));

            if ($request->has('add_category') || $request->has('remove_category')) {
                $frame->changeCategory(FrameCategory::from($request->validated('add_category') ?? $request->validated('remove_category')), $request->has('add_category'));
            }

            if ($request->has('hidden') && $request->boolean('hidden') !== $frame->isHidden()) {
                $request->boolean('hidden') ? $frame->hide() : $frame->show();
            }

            foreach ($request->validated('assignments') ?? [] as $assignment) {
                $frame->assignPage(
                    FrameLayer::from($assignment['layer']),
                    FrameVariant::from($assignment['variant']),
                    $assignment['page_id'] === null ? null : $frame->pages->find($assignment['page_id']),
                );
            }

            $frame->ensureStillPublishable();
        }));

        return to_route('admin.frames.index');
    }

    /**
     * Applies one change to every frame selected in the library.
     */
    public function bulkUpdate(BulkUpdateFramesRequest $request): RedirectResponse
    {
        $this->keepingPublishable(fn () => DB::transaction(fn () => Frame::query()->whereIn('uuid', $request->validated('frames'))->lockForUpdate()->get()->each(function (Frame $frame) use ($request) {
            match (true) {
                $request->has('add_category') => $frame->changeCategory(FrameCategory::from($request->validated('add_category')), true),
                $request->has('remove_category') => $frame->changeCategory(FrameCategory::from($request->validated('remove_category')), false),
                $request->has('orientation') => $frame->update(['orientation' => $request->validated('orientation')]),
                $request->boolean('hidden') && ! $frame->isHidden() => $frame->hide(),
                ! $request->boolean('hidden') && $frame->isHidden() => $frame->show(),
                default => null,
            };

            $frame->ensureStillPublishable();
        })));

        return to_route('admin.frames.index');
    }

    /**
     * Puts the frame in the library; a frame clients could not find or see
     * is turned down with the reason.
     */
    public function publish(Frame $frame): RedirectResponse
    {
        $this->keepingPublishable($frame->publish(...));

        return to_route('admin.frames.index');
    }

    public function ignore(Frame $frame): RedirectResponse
    {
        $frame->ignore();

        return to_route('admin.frames.index');
    }

    public function requeue(Frame $frame): RedirectResponse
    {
        $frame->requeue();

        return to_route('admin.frames.index');
    }

    /**
     * The Sync button: queues a sync now. The flag is set straight away so the
     * screen shows the sync running before a worker picks it up.
     */
    public function sync(): RedirectResponse
    {
        abort_if(blank(config('services.canva.client_id')), 404);
        abort_if(CanvaConnection::current() === null, 409, 'Canva is not connected.');

        Cache::put(SyncCanvaFrames::FLAG, true, 600);
        SyncCanvaFrames::dispatch();

        return to_route('admin.frames.index');
    }

    /**
     * Runs a change, turning down with the reason one that would leave a
     * frame in the library that clients could not find or see.
     */
    private function keepingPublishable(callable $change): void
    {
        try {
            $change();
        } catch (FrameNotPublishable $exception) {
            throw ValidationException::withMessages(['frame' => $exception->getMessage()]);
        }
    }

    /**
     * What the header needs to offer: connect, sync, or nothing when Canva is
     * not configured.
     *
     * @return array{enabled: bool, connected: bool, syncing: bool, last_synced_at: string|null}
     */
    private function canvaState(): array
    {
        $connection = CanvaConnection::current();

        return [
            'enabled' => filled(config('services.canva.client_id')),
            'connected' => $connection !== null,
            'syncing' => Cache::has(SyncCanvaFrames::FLAG),
            'last_synced_at' => $connection?->last_synced_at?->toIso8601String(),
        ];
    }
}
