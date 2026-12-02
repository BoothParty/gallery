<?php

namespace App\Jobs;

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\Frame;
use App\Services\Canva;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Starts two PNG exports of every page of a frame's Canva design, as designed
 * and without background (for pages used as overlays), then leaves the wait
 * for them to AwaitCanvaFrameExport.
 *
 * Unique per frame until both exports are started, rate limits included, so
 * two syncs do not start the same exports twice; the wait holds its own lock.
 */
class ExportCanvaFrame implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Longest side of the exported pages, in pixels: enough for previews. */
    public const int SIZE = 1600;

    /**
     * Seconds the unique lock may outlive a job a deploy cut short.
     */
    public int $uniqueFor = 3600;

    /**
     * Releases do not count, only errors such as a Canva outage: as many as
     * the worker's --tries, which retryUntil() overrides.
     */
    public int $maxExceptions = 3;

    /**
     * @param  CarbonInterface  $canvaUpdatedAt  When Canva last changed the design, as the sync read it.
     */
    public function __construct(
        public Frame $frame,
        public CarbonInterface $canvaUpdatedAt,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->frame->id;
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
     * A rate limit on the second export starts both again a minute later: a
     * release replays the job as it was queued, and Canva's exports are cheap
     * enough to abandon the first one rather than carry its id over.
     */
    public function handle(Canva $canva): void
    {
        try {
            $exportIds = [
                'opaque' => $canva->createExport($this->frame->canva_design_id, $this->format(transparent: false)),
                'transparent' => $canva->createExport($this->frame->canva_design_id, $this->format(transparent: true)),
            ];
        } catch (CanvaDisconnected) {
            return;
        } catch (CanvaRateLimited) {
            $this->release(60);

            return;
        }

        AwaitCanvaFrameExport::dispatch($this->frame, $this->canvaUpdatedAt, $exportIds);
    }

    /**
     * PNG on the longest side of the ratio the sync found, with or without
     * the page's background (a paid Canva feature, which the team has).
     *
     * @return array<string, mixed>
     */
    private function format(bool $transparent): array
    {
        $side = $this->frame->width > $this->frame->height ? 'width' : 'height';

        return ['type' => 'png', $side => self::SIZE, ...($transparent ? ['transparent_background' => true] : [])];
    }
}
