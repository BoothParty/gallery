<?php

namespace App\Jobs;

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Models\Frame;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * Merges each variant of a frame into the images clients see: its
 * background, the sample photo, then its overlay without background, as a
 * WebP for the grid and one for the viewer.
 *
 * One job per frame waits in the queue at a time: the changes made while it
 * waits are all picked up when it runs, since it reads the frame then. A
 * change made while it runs queues the next one.
 */
class ComposeFramePreviews implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Longest edge, in pixels, of the grid image. Cards show frames at 262
     * CSS px at most, so this covers 2x screens.
     */
    public const THUMBNAIL_EDGE = 600;

    /**
     * Longest edge, in pixels, of the viewer image: Canva's export size, so
     * nothing is lost on a 2x screen.
     */
    public const PREVIEW_EDGE = 1600;

    public $tries = 3;

    /**
     * @var list<int>
     */
    public $backoff = [10, 60];

    /**
     * A lost job does not keep the next one out for good.
     */
    public $uniqueFor = 3600;

    public function __construct(public Frame $frame) {}

    public function uniqueId(): string
    {
        return (string) $this->frame->id;
    }

    /**
     * The images of a variant are named after what they are made of, so a
     * variant whose layers did not change is left alone, and a new version
     * gets a new URL the disk can serve as immutable. The previous images
     * keep being served until the new ones are stored, then go. A variant
     * without background loses its images.
     */
    public function handle(): void
    {
        $frame = Frame::query()->with('pages')->find($this->frame->id);

        if ($frame === null) {
            return;
        }

        $replaced = [];

        foreach (FrameVariant::cases() as $variant) {
            $thumbnailColumn = Frame::thumbnailColumn($variant);
            $previewColumn = Frame::previewColumn($variant);
            $paths = $this->compose($frame, $variant);

            if ($frame->{$previewColumn} === $paths[$previewColumn]) {
                continue;
            }

            $replaced[] = $frame->{$thumbnailColumn};
            $replaced[] = $frame->{$previewColumn};
            $frame->forceFill($paths);
        }

        $frame->save();

        if ($stale = array_filter($replaced)) {
            Storage::disk('s3')->delete(array_values($stale));
        }
    }

    /**
     * Store the images of one variant unless they exist already, and give
     * their paths, null without background.
     *
     * @return array<string, string|null>
     */
    private function compose(Frame $frame, FrameVariant $variant): array
    {
        $thumbnailColumn = Frame::thumbnailColumn($variant);
        $previewColumn = Frame::previewColumn($variant);
        $background = $frame->pages->find($frame->pageIdFor(FrameLayer::Background, $variant))?->image_path;

        if ($background === null) {
            return [$thumbnailColumn => null, $previewColumn => null];
        }

        $overlay = $frame->pages->find($frame->pageIdFor(FrameLayer::Overlay, $variant))?->transparent_image_path;
        $samplePhoto = public_path(config("frames.sample_photos.{$frame->orientation->value}.{$variant->value}"));
        $fingerprint = hash('xxh128', implode('|', [
            $background, $overlay, hash_file('xxh128', $samplePhoto), self::THUMBNAIL_EDGE, self::PREVIEW_EDGE,
        ]));
        $name = "frames/{$frame->uuid}/{$variant->value}-{$fingerprint}";
        $paths = [$thumbnailColumn => "{$name}-thumb.webp", $previewColumn => "{$name}.webp"];

        if ($frame->{$previewColumn} === $paths[$previewColumn]) {
            return $paths;
        }

        $manager = new ImageManager(new Driver);
        $image = $manager->decodeBinary($this->read($background));
        $width = $image->width();
        $height = $image->height();
        $image->insert($manager->decodePath($samplePhoto)->cover($width, $height));

        if ($overlay !== null) {
            $image->insert($manager->decodeBinary($this->read($overlay))->cover($width, $height));
        }

        $this->write($paths[$previewColumn], $image->scaleDown(self::PREVIEW_EDGE, self::PREVIEW_EDGE)->encode(new WebpEncoder(quality: 80))->toString());
        $this->write($paths[$thumbnailColumn], $image->scaleDown(self::THUMBNAIL_EDGE, self::THUMBNAIL_EDGE)->encode(new WebpEncoder(quality: 80))->toString());

        return $paths;
    }

    private function read(string $path): string
    {
        return Storage::disk('s3')->get($path) ?? throw new RuntimeException("S3 did not return {$path}.");
    }

    private function write(string $path, string $image): void
    {
        if (! Storage::disk('s3')->put($path, $image)) {
            throw new RuntimeException("S3 did not store {$path}.");
        }
    }
}
