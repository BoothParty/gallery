<?php

namespace Database\Factories;

use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FramePage>
 */
class FramePageFactory extends Factory
{
    /**
     * Define the model's default state: the first page of a design, not
     * mapped to any variant.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'frame_id' => Frame::factory(),
            'position' => 0,
            'photo_slots' => null,
            'variant' => null,
        ];
    }

    /**
     * Carries the one-photo variant.
     */
    public function single(): static
    {
        return $this->state(fn (array $attributes) => [
            'photo_slots' => 1,
            'variant' => FrameVariant::Single,
        ]);
    }

    /**
     * Carries the four-photo variant.
     */
    public function quad(): static
    {
        return $this->state(fn (array $attributes) => [
            'photo_slots' => 4,
            'variant' => FrameVariant::Quad,
        ]);
    }
}
