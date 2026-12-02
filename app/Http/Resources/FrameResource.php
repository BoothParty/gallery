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
     * Slots are sent as page ids, per layer then per variant. Page image URLs
     * are null until the Canva sync has downloaded the page.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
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
            'pages' => $this->pages->map(fn (FramePage $page) => [
                'id' => $page->id,
                'position' => $page->position,
                'image_url' => $page->imageUrl(),
                'transparent_image_url' => $page->transparentImageUrl(),
            ])->all(),
        ];
    }
}
