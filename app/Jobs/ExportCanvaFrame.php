<?php

namespace App\Jobs;

use App\Exceptions\CanvaDisconnected;
use App\Exceptions\CanvaRateLimited;
use App\Models\Frame;
use App\Models\FramePage;
use App\Services\Canva;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Exports every page of a frame's Canva design as PNG, then hands each page
 * to a download job.
 *
 * Canva exports asynchronously: while the export runs, the job dispatches
 * itself again with the export's id rather than holding a worker, since a
 * plain release() would lose that id.
 */
class ExportCanvaFrame implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Longest side of the exported pages, in pixels: enough for previews. */
    public const int SIZE = 1600;

    /**
     * Seconds the unique lock may outlive a job a deploy cut short.
     */
    public int $uniqueFor = 3600;

    /** How long to wait for Canva before giving up, in minutes. */
    public const int TIMEOUT = 10;

    /**
     * @param  CarbonInterface  $canvaUpdatedAt  When Canva last changed the design, as the sync read it.
     * @param  string|null  $exportId  Canva's export job, once started.
     * @param  CarbonInterface|null  $startedAt  When the export was started.
     */
    public function __construct(
        public Frame $frame,
        public CarbonInterface $canvaUpdatedAt,
        public ?string $exportId = null,
        public ?CarbonInterface $startedAt = null,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->frame->id;
    }

    public function handle(Canva $canva): void
    {
        $exportId = $this->exportId;
        $startedAt = $this->startedAt ?? now();

        try {
            $exportId ??= $canva->createExport($this->frame->canva_design_id, $this->format());
            $export = $canva->export($exportId);
        } catch (CanvaDisconnected) {
            return;
        } catch (CanvaRateLimited) {
            // Dispatched again rather than released: a release uses up an attempt and would forget the export.
            self::dispatch($this->frame, $this->canvaUpdatedAt, $exportId, $exportId === null ? null : $startedAt)->delay(60);

            return;
        }

        match ($export['status']) {
            'success' => $this->store($export['urls']),
            'failed' => $this->fail(new RuntimeException("Canva could not export the design {$this->frame->canva_design_id}.")),
            default => $startedAt->diffInMinutes(now()) >= self::TIMEOUT
                ? $this->fail(new RuntimeException('Canva took over '.self::TIMEOUT." minutes to export the design {$this->frame->canva_design_id}."))
                : self::dispatch($this->frame, $this->canvaUpdatedAt, $exportId, $startedAt)->delay(10),
        };
    }

    /**
     * PNG on the longest side of the ratio the sync found. No transparent
     * background: Canva only allows it on paid plans.
     *
     * @return array<string, mixed>
     */
    private function format(): array
    {
        $side = $this->frame->width > $this->frame->height ? 'width' : 'height';

        return ['type' => 'png', $side => self::SIZE];
    }

    /**
     * Pages follow Canva's by position: a page keeps its variant as long as
     * its position still exists, and pages past the design's end go, their
     * variant with them.
     *
     * @param  list<string>  $urls  One per page, in page order.
     */
    private function store(array $urls): void
    {
        $pages = DB::transaction(function () use ($urls) {
            $this->frame->pages()->where('position', '>=', count($urls))->delete();

            $pages = collect(array_keys($urls))->map(
                fn (int $position) => $this->frame->pages()->firstOrCreate(['position' => $position])
            );

            $this->frame->update(['canva_synced_at' => $this->canvaUpdatedAt]);

            return $pages;
        });

        $pages->each(fn (FramePage $page) => DownloadCanvaFramePage::dispatch($page, $urls[$page->position]));
    }
}
