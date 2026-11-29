<?php

namespace App\Jobs;

use App\Models\Frame;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Exports every page of a frame's Canva design as PNG, then hands each page
 * to a download job.
 */
class ExportCanvaFrame implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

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

    public function handle(): void
    {
        //
    }
}
