<?php

namespace App\Http\Resources;

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Frame
 */
class FrameResource extends JsonResource
{
    /**
     * Slots are sent as page ids, per layer then per variant. Designs can run
     * to dozens of pages and signing their URLs is what takes time, so only
     * the pages in a slot are sent, with the first one when there is no
     * background to show; the sheet asks for the others. Categories, colours
     * and themes are option ids, in the order of their lists.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasBackground = count($this->missingVariants()) < count(FrameVariant::cases());
        $listedPages = $this->pages->filter(
            fn (FramePage $page, int $index) => $this->usesPage($page) || ($index === 0 && ! $hasBackground),
        );

        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'status' => $this->status->value,
            'hidden' => $this->isHidden(),
            'orientation' => $this->orientation->value,
            'width' => $this->width,
            'height' => $this->height,
            'categories' => $this->categories->modelKeys(),
            'colors' => $this->colors->modelKeys(),
            'themes' => $this->themes->modelKeys(),
            'canva' => [
                'title' => $this->canva_title,
                'edit_url' => $this->canva_edit_url,
            ],
            'slots' => collect(FrameLayer::cases())->mapWithKeys(fn (FrameLayer $layer) => [
                $layer->value => collect(FrameVariant::cases())->mapWithKeys(fn (FrameVariant $variant) => [
                    $variant->value => $this->pageIdFor($layer, $variant),
                ])->all(),
            ])->all(),
            'pages' => $this->describePages($listedPages),
            'pages_count' => $this->pages->count(),
            'awaiting_pages' => $this->pages->isEmpty()
                || $this->pages->contains(fn (FramePage $page) => $page->thumbnail_path === null && $page->image_path === null),
        ];
    }

    /**
     * Each page comes with its thumbnail, and with the thumbnail of its
     * version without background only when it is an overlay: the screen never
     * shows a page larger than a thumbnail. URLs are null until the Canva
     * sync has downloaded the page.
     *
     * @param  Collection<int, FramePage>  $pages
     * @return list<array{id: int, position: int, thumbnail_url: string|null, transparent_thumbnail_url: string|null}>
     */
    public function describePages(Collection $pages): array
    {
        $overlays = array_map(
            fn (FrameVariant $variant) => $this->pageIdFor(FrameLayer::Overlay, $variant),
            FrameVariant::cases(),
        );

        return $pages->map(fn (FramePage $page) => [
            'id' => $page->id,
            'position' => $page->position,
            'thumbnail_url' => $page->thumbnailUrl(),
            'transparent_thumbnail_url' => in_array($page->id, $overlays, true) ? $page->transparentThumbnailUrl() : null,
        ])->values()->all();
    }
}
