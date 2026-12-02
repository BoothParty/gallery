<?php

namespace App\Jobs;

use App\Models\FramePage;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Stores one exported page of a Canva design on S3, as designed and without
 * background, in place of the previous export of that page.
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
     * @param  string  $transparentUrl  The same page without background.
     */
    public function __construct(
        public FramePage $page,
        public string $url,
        public CarbonInterface $canvaUpdatedAt,
        public string $transparentUrl,
    ) {}

    /**
     * Each export gets its own file names, since the disk serves images as
     * immutable and an overwritten path would stay stale. A download from an
     * export a newer one has replaced is dropped. Both images are downloaded
     * together, before anything is stored, so a failed download leaves the
     * page as it was. The first page gives the design's true ratio, sharper
     * than the listing's thumbnail.
     */
    public function handle(): void
    {
        $frame = $this->page->frame;

        if ($frame->canva_synced_at?->greaterThan($this->canvaUpdatedAt)) {
            return;
        }

        [$image, $transparent] = array_map(
            fn (Response|Throwable $response) => $response instanceof Throwable ? throw $response : $response->throw()->body(),
            Http::pool(fn (Pool $pool) => [
                $pool->timeout(60)->get($this->url),
                $pool->timeout(60)->get($this->transparentUrl),
            ]),
        );
        $name = "frames/{$frame->uuid}/{$this->page->position}-{$this->canvaUpdatedAt->timestamp}";

        $this->store('image_path', "{$name}.png", $image);
        $this->store('transparent_image_path', "{$name}-transparent.png", $transparent);

        if ($this->page->position === 0 && ($size = getimagesizefromstring($image)) !== false) {
            $frame->update(['width' => $size[0], 'height' => $size[1]]);
        }
    }

    /**
     * Put an image on S3, point the page at it, then drop the image it replaces.
     */
    private function store(string $column, string $path, string $image): void
    {
        $previous = $this->page->{$column};

        if (! Storage::disk('s3')->put($path, $image)) {
            throw new RuntimeException("S3 did not store {$path}.");
        }

        $this->page->update([$column => $path]);

        if ($previous !== null && $previous !== $path) {
            Storage::disk('s3')->delete($previous);
        }
    }
}
