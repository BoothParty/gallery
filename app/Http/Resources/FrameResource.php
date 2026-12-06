<?php

namespace App\Http\Resources;

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Frame
 */
class FrameResource extends JsonResource
{
    /**
     * Slots are sent as page ids, per layer then per variant. Each page comes
     * with its thumbnail, and with the thumbnail of its version without
     * background only when it is an overlay: the screen never shows a page
     * larger than a thumbnail. Page image URLs are null until the Canva sync
     * has downloaded the page. Categories, colours and themes are option ids,
     * in the order of their lists.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $overlays = array_map(
            fn (FrameVariant $variant) => $this->pageIdFor(FrameLayer::Overlay, $variant),
            FrameVariant::cases(),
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
            'pages' => $this->pages->map(fn (FramePage $page) => [
                'id' => $page->id,
                'position' => $page->position,
                'thumbnail_url' => $page->thumbnailUrl(),
                'transparent_thumbnail_url' => in_array($page->id, $overlays, true) ? $page->transparentThumbnailUrl() : null,
            ])->all(),
        ];
    }
}
