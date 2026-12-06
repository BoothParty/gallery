<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FrameOptionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkUpdateFramesRequest;
use App\Http\Requests\UpdateFrameRequest;
use App\Http\Resources\FrameResource;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Services\AdminDashboardDataService;
use App\Services\Canva;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FrameController extends Controller
{
    /**
     * Every frame at once, whatever its status: the page splits them into
     * its tabs, and the library stays in the tens. Partial reloads (the
     * polling, a saved change) only compute the props they ask for. The
     * events, colours and themes frames can carry come in the order of their
     * lists.
     */
    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/frames/index', [
            ...$adminDashboardDataService->sidebarData(),
            'frames' => fn () => FrameResource::collection(
                Frame::query()->with(['pages', 'categories'])->latest()->latest('id')->get()
            )->resolve(),
            'options' => fn () => [
                'categories' => $this->optionsOf(FrameOptionKind::Category),
                'colors' => $this->optionsOf(FrameOptionKind::Color),
                'themes' => $this->optionsOf(FrameOptionKind::Theme),
            ],
            'canva' => fn () => $this->canvaState(),
            'samplePhotos' => fn () => array_map(
                fn (array $variants): array => array_map(asset(...), $variants),
                config('frames.sample_photos'),
            ),
        ]);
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
            $frames = Frame::query()->with('categories')->whereIn('uuid', $request->validated('frames'))->lockForUpdate()->get();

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
     * One list of options, in its order; colours come with their hex code.
     *
     * @return list<array{id: int, label: string, hex?: string}>
     */
    private function optionsOf(FrameOptionKind $kind): array
    {
        return FrameOption::query()->ofKind($kind)->get()
            ->map(fn (FrameOption $option): array => [
                'id' => $option->id,
                'label' => $option->label,
                ...($kind === FrameOptionKind::Color ? ['hex' => $option->hex] : []),
            ])
            ->all();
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
