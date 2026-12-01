<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateFrameRequest;
use App\Http\Resources\FrameResource;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Services\AdminDashboardDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
     * Saves one change made on the screen. Page slots go through
     * `assignPage()`, so a page never stays in both layers.
     */
    public function update(UpdateFrameRequest $request, Frame $frame): RedirectResponse
    {
        DB::transaction(function () use ($request, $frame) {
            $frame->update($request->safe()->only(['name', 'categories', 'orientation']));

            if ($request->has('hidden') && $request->boolean('hidden') !== $frame->isHidden()) {
                $request->boolean('hidden') ? $frame->hide() : $frame->show();
            }

            foreach ($request->validated('slots') ?? [] as $layer => $variants) {
                foreach ($variants as $variant => $pageId) {
                    $frame->assignPage(
                        FrameLayer::from($layer),
                        FrameVariant::from($variant),
                        $pageId === null ? null : $frame->pages->find($pageId),
                    );
                }
            }
        });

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
