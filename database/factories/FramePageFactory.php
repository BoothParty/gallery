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
}
