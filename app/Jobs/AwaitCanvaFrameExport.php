<?php

namespace App\Jobs;

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\Frame;
use App\Models\FramePage;
use App\Services\Canva;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Waits for the two Canva exports of a frame, as designed and without
 * background, by releasing itself until both are done, then maps the pages
 * and hands each one to a download job.
 *
 * Unique per frame while it waits, so an export started meanwhile by another
 * sync is not stored over this one: its own wait is never queued.
 */
class AwaitCanvaFrameExport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** How long to wait for Canva before giving up, in minutes. */
    public const int TIMEOUT = 10;

    /**
     * Seconds the unique lock may outlive a job a deploy cut short.
     */
    public int $uniqueFor = 3600;

    /**
     * Releases do not count, only errors such as a Canva outage: as many as
     * the worker's --tries, which retryUntil() overrides.
     */
    public int $maxExceptions = 3;

    /** When the exports were started, which the wait is measured from. */
    public CarbonInterface $startedAt;

    /**
     * @param  CarbonInterface  $canvaUpdatedAt  When Canva last changed the design, as the sync read it.
     * @param  array{opaque: string, transparent: string}  $exportIds  Canva's export jobs.
     */
    public function __construct(
        public Frame $frame,
        public CarbonInterface $canvaUpdatedAt,
        public array $exportIds,
    ) {
        $this->startedAt = now();
    }

    public function uniqueId(): string
    {
        return (string) $this->frame->id;
    }

    /**
     * A few minutes past the timeout, so the last check, even one a rate limit
     * put off by a minute, still runs and fails with a clear message. Only a
     * backed up queue leaves it to the worker, which then fails the job as
     * attempted too many times.
     */
    public function retryUntil(): CarbonInterface
    {
        return $this->deadline()->addMinutes(5);
    }

    /**
     * Both exports are asked for at every check, a release replaying the job
     * as it was queued. Once both succeeded, they must have the same page
     * count: a design edited between the two exports fails, and the next sync
     * exports it again, the design being newer.
     */
    public function handle(Canva $canva): void
    {
        try {
            $exports = array_map(fn (string $exportId) => $canva->export($exportId), $this->exportIds);
        } catch (CanvaDisconnected) {
            return;
        } catch (CanvaRateLimited) {
            $this->checkAgainIn(60);

            return;
        }

        $statuses = array_column($exports, 'status');

        if (in_array('failed', $statuses, true)) {
            $this->fail(new RuntimeException("Canva could not export the design {$this->frame->canva_design_id}."));
        } elseif ($statuses !== ['success', 'success']) {
            $this->checkAgainIn(10);
        } elseif (count($exports['opaque']['urls']) !== count($exports['transparent']['urls'])) {
            $this->fail(new RuntimeException("The design {$this->frame->canva_design_id} changed while it was exported."));
        } else {
            $this->store($exports['opaque']['urls'], $exports['transparent']['urls']);
        }
    }

    /**
     * When Canva stops being waited for.
     */
    private function deadline(): CarbonInterface
    {
        return $this->startedAt->copy()->addMinutes(self::TIMEOUT);
    }

    /**
     * Release the job for another check, unless the wait is over.
     */
    private function checkAgainIn(int $seconds): void
    {
        if ($this->deadline()->isPast()) {
            $this->fail(new RuntimeException('Canva took over '.self::TIMEOUT." minutes to export the design {$this->frame->canva_design_id}."));
        } else {
            $this->release($seconds);
        }
    }

    /**
     * Pages follow Canva's by position: a page keeps its slots as long as its
     * position still exists, and pages past the design's end go, their slots
     * emptied by the database and their images deleted by the page model once
     * the transaction is committed.
     *
     * @param  list<string>  $urls  One per page, in page order.
     * @param  list<string>  $transparentUrls  The same pages without background.
     */
    private function store(array $urls, array $transparentUrls): void
    {
        $pages = DB::transaction(function () use ($urls) {
            $this->frame->pages()->where('position', '>=', count($urls))->get()->each->delete();

            $pages = collect(array_keys($urls))->map(
                fn (int $position) => $this->frame->pages()->firstOrCreate(['position' => $position])
            );

            $this->frame->update(['canva_synced_at' => $this->canvaUpdatedAt]);

            return $pages;
        });

        $pages->each(fn (FramePage $page) => DownloadCanvaFramePage::dispatch(
            $page,
            $urls[$page->position],
            $this->canvaUpdatedAt,
            $transparentUrls[$page->position],
        ));
    }
}
