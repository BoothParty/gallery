<?php

namespace App\Http\Resources;

use App\Enums\FrameCategory;
use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FramePage;
use App\Services\SignedStorageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Frame
 */
class FrameResource extends JsonResource
{
    /**
     * Slots are sent as page ids, per layer then per variant.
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
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'canva' => [
                'design_id' => $this->canva_design_id,
                'title' => $this->canva_title,
                'edit_url' => $this->canva_edit_url,
                'updated_at' => $this->canva_updated_at?->toIso8601String(),
            ],
            'slots' => collect(FrameLayer::cases())->mapWithKeys(fn (FrameLayer $layer) => [
                $layer->value => collect(FrameVariant::cases())->mapWithKeys(fn (FrameVariant $variant) => [
                    $variant->value => $this->pageIdFor($layer, $variant),
                ])->all(),
            ])->all(),
            'can_be_published' => $this->canBePublished(),
            'missing_variants' => array_map(fn (FrameVariant $variant) => $variant->value, $this->missingVariants()),
            'pages' => $this->pages->map(fn (FramePage $page) => [
                'id' => $page->id,
                'position' => $page->position,
                // Missing until the Canva sync has downloaded the page.
                'image_url' => $page->image_path ? SignedStorageUrl::for($page->image_path) : null,
                'transparent_image_url' => $page->transparent_image_path ? SignedStorageUrl::for($page->transparent_image_path) : null,
            ])->all(),
        ];
    }
}
