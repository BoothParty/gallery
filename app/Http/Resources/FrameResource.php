<?php

namespace App\Http\Resources;

use App\Enums\FrameCategory;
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
     * Whether the frame can be published, and which variants it lacks, are
     * worked out from the pages already loaded rather than with a query per
     * frame; they follow the same rules as `Frame::canBePublished()` and
     * `Frame::missingVariants()`.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $mapped = $this->pages->pluck('variant')->filter();
        $missing = array_values(array_filter(
            FrameVariant::cases(),
            fn (FrameVariant $variant) => ! $mapped->contains($variant),
        ));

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
            'can_be_published' => $this->categories->isNotEmpty() && $mapped->isNotEmpty(),
            'missing_variants' => array_map(fn (FrameVariant $variant) => $variant->value, $missing),
            'pages' => $this->pages->map(fn (FramePage $page) => [
                'id' => $page->id,
                'position' => $page->position,
                'variant' => $page->variant?->value,
                // Missing until the Canva sync has downloaded the page.
                'image_url' => $page->image_path ? SignedStorageUrl::for($page->image_path) : null,
            ])->all(),
        ];
    }
}
