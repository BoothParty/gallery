<?php

namespace App\Console\Commands;

use App\Jobs\ComposeFramePreviews as ComposeFramePreviewsJob;
use App\Models\Frame;
use Illuminate\Console\Command;

class ComposeFramePreviews extends Command
{
    /**
     * @var string
     */
    protected $signature = 'frames:compose-previews';

    /**
     * @var string
     */
    protected $description = 'Queue the composition of every frame’s client images; frames whose layers did not change are skipped';

    /**
     * Run once for the frames composed before previews existed, and after
     * replacing a sample photo.
     */
    public function handle(): int
    {
        $count = 0;

        Frame::query()->eachById(function (Frame $frame) use (&$count): void {
            ComposeFramePreviewsJob::dispatch($frame);
            $count++;
        });

        $this->info("{$count} frames queued.");

        return self::SUCCESS;
    }
}
