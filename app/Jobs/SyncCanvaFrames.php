<?php

namespace App\Jobs;

use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Services\Canva;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the Canva frames folder: imports new designs for review, within the
 * configured cap of frames waiting for review, and exports again the ones
 * changed in Canva since their last export.
 */
class SyncCanvaFrames implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Cache key set while a sync is queued or running, for the frames screen.
     */
    public const string FLAG = 'canva-syncing';

    /**
     * Name given to a design Canva lists without a title.
     */
    public const string UNTITLED = 'Untitled design';

    /**
     * Seconds the unique lock may outlive a sync a deploy cut short; without
     * it, the hourly sync would never run again.
     */
    public int $uniqueFor = 3600;

    /**
     * Rate limits release the job: keep trying for an hour rather than for a
     * fixed number of attempts.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    /**
     * Past the cap of frames waiting for review, new designs wait for a later
     * sync, while known ones further down the folder are still looked at.
     *
     * A disconnected Canva ends the sync until an admin connects again. A rate
     * limited sync keeps the syncing flag, as it runs again a minute later.
     */
    public function handle(Canva $canva): void
    {
        Cache::put(self::FLAG, true, 600);
        $rateLimited = false;

        try {
            if (CanvaConnection::current() === null) {
                return;
            }

            $room = max(0, (int) config('services.canva.max_pending') - Frame::query()->where('status', FrameStatus::Pending)->count());

            foreach ($canva->folderDesigns((string) config('services.canva.folder_id')) as $design) {
                $updatedAt = Carbon::createFromTimestamp($design['updated_at']);
                $frame = Frame::query()->firstWhere('canva_design_id', $design['id']);

                if ($frame === null) {
                    if ($room > 0) {
                        $room--;
                        ExportCanvaFrame::dispatch($this->import($design, $updatedAt), $updatedAt);
                    }

                    continue;
                }

                if ($frame->status !== FrameStatus::Ignored
                    && ($frame->canva_synced_at === null || $updatedAt->greaterThan($frame->canva_synced_at))) {
                    $this->refresh($frame, $design, $updatedAt);
                    ExportCanvaFrame::dispatch($frame, $updatedAt);
                }
            }

            CanvaConnection::current()?->update(['last_synced_at' => now()]);
        } catch (CanvaDisconnected) {
        } catch (CanvaRateLimited) {
            $rateLimited = true;
            $this->release(60);
        } finally {
            if (! $rateLimited) {
                Cache::forget(self::FLAG);
            }
        }
    }

    /**
     * A new design, waiting for review. Only its ratio can be told from Canva:
     * name and categories are left to the admin.
     *
     * @param  array<string, mixed>  $design
     */
    private function import(array $design, CarbonInterface $updatedAt): Frame
    {
        $width = (int) ($design['thumbnail']['width'] ?? 1200);
        $height = (int) ($design['thumbnail']['height'] ?? 1800);

        return Frame::create([
            'name' => $design['title'] ?? self::UNTITLED,
            'status' => FrameStatus::Pending,
            'orientation' => $width > $height ? FrameOrientation::Landscape : FrameOrientation::Portrait,
            'width' => $width,
            'height' => $height,
            'categories' => [],
            'canva_design_id' => $design['id'],
            'canva_title' => $design['title'] ?? self::UNTITLED,
            'canva_edit_url' => $design['urls']['edit_url'],
            'canva_updated_at' => $updatedAt,
        ]);
    }

    /**
     * A known design Canva has changed, or whose export never went through.
     * A published frame changed in Canva goes back to review: clients stop
     * seeing it until an admin publishes it again.
     *
     * @param  array<string, mixed>  $design
     */
    private function refresh(Frame $frame, array $design, CarbonInterface $updatedAt): void
    {
        $changedInCanva = $frame->canva_synced_at !== null;

        $frame->fill([
            'canva_title' => $design['title'] ?? self::UNTITLED,
            'canva_edit_url' => $design['urls']['edit_url'],
            'canva_updated_at' => $updatedAt,
        ]);

        if ($changedInCanva && $frame->status === FrameStatus::Published) {
            $frame->status = FrameStatus::Pending;
        }

        $frame->save();
    }
}
