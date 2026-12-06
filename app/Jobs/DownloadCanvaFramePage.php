<?php

namespace App\Jobs;

use App\Models\FramePage;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Stores one exported page of a Canva design on S3, in place of the previous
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
     * A page the design lost since the export has nothing left to store.
     */
    public $deleteWhenMissingModels = true;

    /**
     * @param  string  $url  Canva's download link, valid for 24 hours.
     * @param  CarbonInterface  $canvaUpdatedAt  The Canva date of the export that queued this download.
     */
    public function __construct(public FramePage $page, public string $url, public CarbonInterface $canvaUpdatedAt) {}

    /**
     * Each export gets its own file name, since the disk serves images as
     * immutable and an overwritten path would stay stale. A download from an
     * export a newer one has replaced is dropped. The first page gives the
     * design's true ratio, sharper than the listing's thumbnail.
     */
    public function handle(): void
    {
        $frame = $this->page->frame;

        if ($frame->canva_synced_at?->greaterThan($this->canvaUpdatedAt)) {
            return;
        }

        $image = Http::timeout(60)->get($this->url)->throw()->body();
        $path = "frames/{$frame->uuid}/{$this->page->position}-{$this->canvaUpdatedAt->timestamp}.png";
        $previous = $this->page->image_path;

        if (! Storage::disk('s3')->put($path, $image)) {
            throw new RuntimeException("S3 did not store {$path}.");
        }

        $this->page->update(['image_path' => $path]);

        if ($previous !== null && $previous !== $path) {
            Storage::disk('s3')->delete($previous);
        }

        if ($this->page->position === 0 && ($size = getimagesizefromstring($image)) !== false) {
            $frame->update(['width' => $size[0], 'height' => $size[1]]);
        }
    }
}
