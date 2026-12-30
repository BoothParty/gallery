<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FrameOptionKind;
use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkUpdateFramesRequest;
use App\Http\Requests\DuplicateFrameRequest;
use App\Http\Requests\UpdateFrameRequest;
use App\Http\Resources\FrameResource;
use App\Jobs\ExportCanvaFrame;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Services\AdminDashboardDataService;
use App\Services\Canva;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FrameController extends Controller
{
    /**
     * Every frame at once, whatever its status: the page splits them into
     * its tabs. Partial reloads (the polling, a saved change) only compute the
     * props they ask for. The events, colours and themes frames can carry come
     * in the order of their lists.
     */
    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/frames/index', [
            ...$adminDashboardDataService->sidebarData(),
            'frames' => fn () => FrameResource::collection(
                Frame::query()->with(['pages', 'categories', 'colors', 'themes'])->latest()->latest('id')->get()
            )->resolve(),
            'options' => fn () => [
                'categories' => FrameOption::listOf(FrameOptionKind::Category),
                'colors' => FrameOption::listOf(FrameOptionKind::Color),
                'themes' => FrameOption::listOf(FrameOptionKind::Theme),
            ],
            'canva' => fn () => $this->canvaState(),
            'samplePhotos' => fn () => array_map(
                fn (array $variants): array => array_map(asset(...), $variants),
                config('frames.sample_photos'),
            ),
        ]);
    }

    /**
     * Every page of the frame open in the sheet: the list only has those its
     * cards show.
     */
    public function pages(Frame $frame): JsonResponse
    {
        return response()->json(FrameResource::make($frame)->describePages($frame->pages));
    }

    /**
     * Saves one change made on the screen. Two changes of the same frame wait
     * for each other rather than overwrite each other. The options it points
     * at are locked first, as a list being saved locks them before the
     * frames, so the two wait for each other too.
     */
    public function update(UpdateFrameRequest $request, Frame $frame): RedirectResponse
    {
        DB::transaction(function () use ($request, $frame) {
            $change = $request->validated();

            FrameOption::lockReferencedBy($change);
            $frame->newQuery()->lockForUpdate()->findOrFail($frame->id)->applyChange($change);
        });

        return to_route('admin.frames.index');
    }

    /**
     * Applies one change to every frame selected in the library, its options
     * locked first as for one frame.
     */
    public function bulkUpdate(BulkUpdateFramesRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $change = $request->safe()->except('frames');

            FrameOption::lockReferencedBy($change);
            $frames = Frame::query()->with(['categories', 'colors', 'themes'])->whereIn('uuid', $request->validated('frames'))->lockForUpdate()->get();

            $frames->each(fn (Frame $frame) => $frame->applyChange($change));
        });

        return to_route('admin.frames.index');
    }

    /**
     * Puts the frame in the library; a frame clients could not find or see
     * is turned down with the reason. Judged under the same lock as a change,
     * so a category removed meanwhile cannot slip into the library.
     */
    public function publish(Frame $frame): RedirectResponse
    {
        DB::transaction(function () use ($frame) {
            $frame->newQuery()->lockForUpdate()->findOrFail($frame->id)->publish();
        });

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
     * The Duplicate menu of a frame's sheet: a copy on the same Canva design,
     * or on a copy of the design made in Canva, whose export is queued at
     * once. The screen opens the copy. A connection made before copies
     * existed lacks Canva's permission for them, and is told to reconnect.
     */
    public function duplicate(DuplicateFrameRequest $request, Frame $frame, Canva $canva): RedirectResponse
    {
        if (! $request->boolean('with_canva')) {
            $copy = $frame->duplicate();
        } else {
            abort_if(! Canva::isConfigured() || CanvaConnection::current() === null, 409, 'Canva is not connected.');

            try {
                $design = $canva->copyDesign($frame->canva_design_id, (string) config('services.canva.folder_id'));
            } catch (CanvaDisconnected|CanvaRateLimited|RequestException $exception) {
                return back()->withErrors(['frame' => $exception instanceof RequestException && $exception->response->status() === 403
                    ? 'Canva refused the copy: reconnect Canva to allow it.'
                    : 'Canva could not copy the design. Try again in a moment.']);
            }

            $updatedAt = Carbon::createFromTimestamp($design['updated_at']);
            $copy = $frame->duplicateWithDesign($design, $updatedAt);
            ExportCanvaFrame::dispatch($copy, $updatedAt);
        }

        Inertia::flash('frame_duplicated', $copy->uuid);

        return to_route('admin.frames.index');
    }

    /**
     * The Sync button: queues a sync now. The flag is set straight away so the
     * screen shows the sync running before a worker picks it up.
     */
    public function sync(): RedirectResponse
    {
        abort_unless(Canva::isConfigured(), 404);
        abort_if(CanvaConnection::current() === null, 409, 'Canva is not connected.');

        SyncCanvaFrames::markSyncing();
        SyncCanvaFrames::dispatch();

        return to_route('admin.frames.index');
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
            'enabled' => Canva::isConfigured(),
            'connected' => $connection !== null,
            'syncing' => Cache::has(SyncCanvaFrames::FLAG),
            'last_synced_at' => $connection?->last_synced_at?->toIso8601String(),
        ];
    }
}
