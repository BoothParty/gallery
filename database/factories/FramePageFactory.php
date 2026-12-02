<?php

namespace Database\Factories;

use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FramePage>
 */
class FramePageFactory extends Factory
{
    /**
     * Define the model's default state: the first page of a design, used by
     * no slot.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'frame_id' => Frame::factory(),
            'position' => 0,
        ];
    }

    /**
     * A page the sync has downloaded: both versions and their thumbnails,
     * named after `$name` the way the download job names them.
     */
    public function downloaded(string $name): static
    {
        return $this->state([
            'image_path' => "{$name}.png",
            'transparent_image_path' => "{$name}-transparent.png",
            'thumbnail_path' => "{$name}-thumb.webp",
            'transparent_thumbnail_path' => "{$name}-transparent-thumb.webp",
        ]);
    }
}
