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
     * Seconds the flag outlives a sync a worker never finished, so the screen
     * does not show it running forever.
     */
    public const int FLAG_TTL = 600;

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
     * Releases do not count, only errors such as a Canva outage: as many as
     * the worker's --tries, which retryUntil() overrides.
     */
    public int $maxExceptions = 3;

    /**
     * Tell the frames screen a sync is queued or running.
     */
    public static function markSyncing(): void
    {
        Cache::put(self::FLAG, true, self::FLAG_TTL);
    }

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
     * Known frames are looked up a hundred designs at a time, the size of
     * one page of Canva's listing. Every frame of a design follows it, a
     * design several frames share included.
     *
     * A disconnected Canva ends the sync until an admin connects again. A rate
     * limited sync keeps the syncing flag, as it runs again a minute later.
     */
    public function handle(Canva $canva): void
    {
        self::markSyncing();
        $rateLimited = false;

        try {
            if (CanvaConnection::current() === null) {
                return;
            }

            $room = max(0, (int) config('services.canva.max_pending') - Frame::query()->where('status', FrameStatus::Pending)->count());

            foreach ($canva->folderDesigns((string) config('services.canva.folder_id'))->chunk(100) as $designs) {
                $frames = Frame::query()->whereIn('canva_design_id', $designs->pluck('id')->all())->get()->groupBy('canva_design_id');

                foreach ($designs as $design) {
                    $updatedAt = Carbon::createFromTimestamp($design['updated_at']);

                    if (! $frames->has($design['id'])) {
                        if ($room > 0) {
                            $room--;
                            $frames->put($design['id'], collect([$frame = $this->import($design, $updatedAt)]));
                            ExportCanvaFrame::dispatch($frame, $updatedAt);
                        }

                        continue;
                    }

                    // ponytail: each frame of a shared design is exported on its own, one export per frame; share the pages if designs get cloned a lot.
                    foreach ($frames->get($design['id']) as $frame) {
                        if ($frame->status !== FrameStatus::Ignored
                            && ($frame->canva_synced_at === null || $updatedAt->greaterThan($frame->canva_synced_at))) {
                            $this->refresh($frame, $design, $updatedAt);
                            ExportCanvaFrame::dispatch($frame, $updatedAt);
                        } elseif ($frame->updated_at->lessThan(now()->subWeek())) {
                            // Canva gives a new edit link at every listing, good for 30 days: saving each one would write every frame every hour.
                            // shortcut: any save of the frame puts this off, give the link its own date if frames get edited every week.
                            $frame->updateQuietly(['canva_edit_url' => $design['urls']['edit_url']]);
                        }
                    }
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
     * A new design, waiting for review: the model's defaults make it pending,
     * without categories. Only its ratio can be told from Canva: name and
     * categories are left to the admin.
     *
     * @param  array<string, mixed>  $design
     */
    private function import(array $design, CarbonInterface $updatedAt): Frame
    {
        $width = (int) ($design['thumbnail']['width'] ?? 1200);
        $height = (int) ($design['thumbnail']['height'] ?? 1800);
        $canva = self::canvaAttributes($design, $updatedAt);

        return Frame::create([
            ...$canva,
            'name' => $canva['canva_title'],
            'orientation' => $width > $height ? FrameOrientation::Landscape : FrameOrientation::Portrait,
            'width' => $width,
            'height' => $height,
            'canva_design_id' => $design['id'],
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

        $frame->fill(self::canvaAttributes($design, $updatedAt));

        if ($changedInCanva && $frame->status === FrameStatus::Published) {
            $frame->status = FrameStatus::Pending;
        }

        $frame->save();
    }

    /**
     * What Canva says of a design, as the frame keeps it.
     *
     * @param  array<string, mixed>  $design
     * @return array{canva_title: string, canva_edit_url: string, canva_updated_at: CarbonInterface}
     */
    public static function canvaAttributes(array $design, CarbonInterface $updatedAt): array
    {
        return [
            'canva_title' => $design['title'] ?? self::UNTITLED,
            'canva_edit_url' => $design['urls']['edit_url'],
            'canva_updated_at' => $updatedAt,
        ];
    }
}
