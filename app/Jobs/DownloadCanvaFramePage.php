<?php

namespace App\Jobs;

use App\Models\FramePage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stores one exported page of a Canva design on S3.
 */
class DownloadCanvaFramePage implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $url  Canva's download link, valid for 24 hours.
     */
    public function __construct(public FramePage $page, public string $url) {}

    public function handle(): void
    {
        //
    }
}
