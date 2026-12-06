<?php

namespace App\Jobs;

use App\Models\Frame;
use App\Models\FramePage;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

/**
 * Stores one exported page of a Canva design on S3, as designed and without
 * background, each with a WebP thumbnail, in place of the previous export of
 * that page.
 */
class DownloadCanvaFramePage implements ShouldQueue
{
    use Queueable;

    /**
     * Longest edge, in pixels, of a thumbnail. The admin screen shows pages
     * at 172 CSS px at most, so this covers 2x screens.
     */
    public const THUMBNAIL_EDGE = 400;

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
     * together, and their thumbnails made, before anything is stored, so a
     * failed download leaves the page as it was. The first page gives the
     * design's true ratio, sharper than the listing's thumbnail.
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

        $thumbnail = $this->thumbnail($image);
        $transparentThumbnail = $this->thumbnail($transparent);

        $this->store('image_path', "{$name}.png", $image);
        $this->store('transparent_image_path', "{$name}-transparent.png", $transparent);
        $this->store('thumbnail_path', "{$name}-thumb.webp", $thumbnail);
        $this->store('transparent_thumbnail_path', "{$name}-transparent-thumb.webp", $transparentThumbnail);

        if ($this->page->position === 0 && ($size = getimagesizefromstring($image)) !== false) {
            $frame->update(['width' => $size[0], 'height' => $size[1]]);
        }
    }

    /**
     * A page that never got stored leaves its frame unsynced, so the next sync
     * exports the design again instead of taking it as up to date.
     */
    public function failed(?Throwable $exception): void
    {
        Frame::query()->whereKey($this->page->frame_id)
            ->where('canva_synced_at', $this->canvaUpdatedAt)
            ->update(['canva_synced_at' => null]);
    }

    /**
     * A WebP of the image no larger than `THUMBNAIL_EDGE`, transparency kept.
     */
    private function thumbnail(string $image): string
    {
        return (new ImageManager(new Driver))->decodeBinary($image)
            ->scaleDown(width: self::THUMBNAIL_EDGE, height: self::THUMBNAIL_EDGE)
            ->encode(new WebpEncoder(quality: 80))
            ->toString();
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
