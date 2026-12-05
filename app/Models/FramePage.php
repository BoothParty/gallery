<?php

namespace App\Models;

use App\Services\SignedStorageUrl;
use Database\Factories\FramePageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * One page of a frame's Canva design. Only the pages the frame uses as a
 * background or an overlay reach clients.
 */
class FramePage extends Model
{
    /** @use HasFactory<FramePageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'position',
        'image_path',
        'transparent_image_path',
        'thumbnail_path',
        'transparent_thumbnail_path',
    ];

    /**
     * A page deleted through its model takes its images and their thumbnails
     * with it, once the deletion is committed. The database cascade from a
     * deleted frame skips model events: `Frame` deletes its pages through
     * here first.
     *
     * A new export of a page the frame shows, or the loss of one (the
     * database empties its slots), changes what clients see: the frame's
     * images are composed again.
     */
    protected static function booting(): void
    {
        static::updated(function (FramePage $page): void {
            if ($page->wasChanged(['image_path', 'transparent_image_path']) && $page->frame->usesPage($page)) {
                $page->frame->composePreviews();
            }
        });

        // Loaded before the database empties the slots holding the page.
        static::deleting(fn (FramePage $page) => $page->loadMissing('frame'));

        static::deleted(function (FramePage $page): void {
            $paths = array_values(array_filter([
                $page->image_path,
                $page->transparent_image_path,
                $page->thumbnail_path,
                $page->transparent_thumbnail_path,
            ]));

            if ($paths !== []) {
                DB::afterCommit(fn () => Storage::disk('s3')->delete($paths));
            }

            if ($page->frame?->usesPage($page)) {
                $page->frame->composePreviews();
            }
        });
    }

    /**
     * @return BelongsTo<Frame, $this>
     */
    public function frame(): BelongsTo
    {
        return $this->belongsTo(Frame::class);
    }

    /**
     * A small WebP of the page, or the page itself when it was downloaded
     * before thumbnails existed; null until the sync has downloaded it.
     */
    public function thumbnailUrl(): ?string
    {
        $path = $this->thumbnail_path ?? $this->image_path;

        return $path ? SignedStorageUrl::for($path) : null;
    }

    /**
     * A small WebP of the page without background, or that version itself
     * when it was downloaded before thumbnails existed; null until the sync
     * has downloaded it.
     */
    public function transparentThumbnailUrl(): ?string
    {
        $path = $this->transparent_thumbnail_path ?? $this->transparent_image_path;

        return $path ? SignedStorageUrl::for($path) : null;
    }
}
