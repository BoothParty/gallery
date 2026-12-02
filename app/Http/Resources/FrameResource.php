<?php

namespace App\Http\Resources;

use App\Enums\FrameCategory;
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
     * with its thumbnail; the full export only for a background, shown larger
     * in the result, and the version without background only for an overlay.
     * Page image URLs are null until the Canva sync has downloaded the page.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pageIdsIn = fn (FrameLayer $layer) => array_map(
            fn (FrameVariant $variant) => $this->pageIdFor($layer, $variant),
            FrameVariant::cases(),
        );
        $backgrounds = $pageIdsIn(FrameLayer::Background);
        $overlays = $pageIdsIn(FrameLayer::Overlay);

        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'status' => $this->status->value,
            'hidden' => $this->isHidden(),
            'orientation' => $this->orientation->value,
            'width' => $this->width,
            'height' => $this->height,
            'categories' => $this->categories->map(fn (FrameCategory $category) => $category->value)->values()->all(),
            'canva' => [
                'title' => $this->canva_title,
                'edit_url' => $this->canva_edit_url,
            ],
            'slots' => collect(FrameLayer::cases())->mapWithKeys(fn (FrameLayer $layer) => [
                $layer->value => collect(FrameVariant::cases())->mapWithKeys(fn (FrameVariant $variant) => [
                    $variant->value => $this->pageIdFor($layer, $variant),
                ])->all(),
            ])->all(),
            'pages' => $this->pages->map(function (FramePage $page) use ($backgrounds, $overlays) {
                $overlay = in_array($page->id, $overlays, true);

                return [
                    'id' => $page->id,
                    'position' => $page->position,
                    'thumbnail_url' => $page->thumbnailUrl(),
                    'image_url' => in_array($page->id, $backgrounds, true) ? $page->imageUrl() : null,
                    'transparent_thumbnail_url' => $overlay ? $page->transparentThumbnailUrl() : null,
                    'transparent_image_url' => $overlay ? $page->transparentImageUrl() : null,
                ];
            })->all(),
        ];
    }
}
