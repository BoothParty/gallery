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
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Exports every page of a frame's Canva design as PNG twice, as designed and
 * without background (for pages used as overlays), then hands each page to a
 * download job.
 *
        Storage::disk('s3')->delete($lostImages);

        $pages->each(fn (FramePage $page) => DownloadCanvaFramePage::dispatch(
            $page,
            $urls[$page->position],
            $this->canvaUpdatedAt,
            $transparentUrls[$page->position] ?? null,
        ));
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
     * @param  array{opaque?: string, transparent?: string}  $exportIds  Canva's export jobs, once started.
     * @param  CarbonInterface|null  $startedAt  When the first export was started.
     */
    public function __construct(
        public Frame $frame,
        public CarbonInterface $canvaUpdatedAt,
        public array $exportIds = [],
        public ?CarbonInterface $startedAt = null,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->frame->id;
    }

    public function handle(Canva $canva): void
    {
        $exportIds = $this->exportIds;
        $startedAt = $this->startedAt ?? now();

        try {
            $exportIds['opaque'] ??= $canva->createExport($this->frame->canva_design_id, $this->format(transparent: false));
            $exportIds['transparent'] ??= $canva->createExport($this->frame->canva_design_id, $this->format(transparent: true));
            $exports = array_map(fn (string $exportId) => $canva->export($exportId), $exportIds);
        } catch (CanvaDisconnected) {
            return;
        } catch (CanvaRateLimited) {
            self::dispatch($this->frame, $this->canvaUpdatedAt, $exportIds, $exportIds === [] ? null : $startedAt)->delay(60);

            return;
        }

        $statuses = array_column($exports, 'status');

        match (true) {
            in_array('failed', $statuses, true) => $this->fail(new RuntimeException("Canva could not export the design {$this->frame->canva_design_id}.")),
            // Edited between the two exports: the next sync exports it again, the design being newer.
            $statuses === ['success', 'success'] && count($exports['opaque']['urls']) !== count($exports['transparent']['urls']) => $this->fail(new RuntimeException("The design {$this->frame->canva_design_id} changed while it was exported.")),
            $statuses === ['success', 'success'] => $this->store($exports['opaque']['urls'], $exports['transparent']['urls']),
            $startedAt->diffInMinutes(now()) >= self::TIMEOUT => $this->fail(new RuntimeException('Canva took over '.self::TIMEOUT." minutes to export the design {$this->frame->canva_design_id}.")),
            default => self::dispatch($this->frame, $this->canvaUpdatedAt, $exportIds, $startedAt)->delay(10),
        };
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

    /**
     * Pages follow Canva's by position: a page keeps its slots as long as its
     * position still exists, and pages past the design's end go, their slots
     * emptied by the database and their image deleted.
     *
     * @param  list<string>  $urls  One per page, in page order.
     * @param  list<string>  $transparentUrls  The same pages without background.
     */
    private function store(array $urls, array $transparentUrls): void
    {
        $lost = $this->frame->pages()->where('position', '>=', count($urls));
        $lostImages = $lost->clone()->get(['image_path', 'transparent_image_path'])
            ->flatMap(fn (FramePage $page) => [$page->image_path, $page->transparent_image_path])
            ->filter()
            ->all();

        $pages = DB::transaction(function () use ($urls, $lost) {
            $lost->delete();

            $pages = collect(array_keys($urls))->map(
                fn (int $position) => $this->frame->pages()->firstOrCreate(['position' => $position])
            );

            $this->frame->update(['canva_synced_at' => $this->canvaUpdatedAt]);

            return $pages;
        });

        Storage::disk('s3')->delete($lostImages);

        $pages->each(fn (FramePage $page) => DownloadCanvaFramePage::dispatch(
            $page,
            $urls[$page->position],
            $this->canvaUpdatedAt,
            $transparentUrls[$page->position] ?? null,
        ));
    }
}
