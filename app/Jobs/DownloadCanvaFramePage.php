<?php

namespace App\Jobs;

use App\Models\FramePage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Stores one exported page of a Canva design on S3, overwriting the previous
 * export of that page.
 */
class DownloadCanvaFramePage implements ShouldQueue
{
    use Queueable;

    /**
     * Canva's link stays valid for 24 hours, plenty for a few retries.
     */
    public $tries = 3;

    /**
     * @var list<int>
     */
    public $backoff = [10, 60];

    /**
     * @param  string  $url  Canva's download link, valid for 24 hours.
     */
    public function __construct(public FramePage $page, public string $url) {}

    public function handle(): void
    {
        $image = Http::timeout(60)->get($this->url)->throw()->body();
        $frame = $this->page->frame;
        $path = "frames/{$frame->uuid}/{$this->page->position}.png";

        Storage::disk('s3')->put($path, $image);
        $this->page->update(['image_path' => $path]);

        // The first page gives the design's true ratio, sharper than the listing's thumbnail.
        if ($this->page->position === 0 && ($size = getimagesizefromstring($image)) !== false) {
            $frame->update(['width' => $size[0], 'height' => $size[1]]);
        }
    }
}
