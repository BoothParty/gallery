<?php

namespace Database\Factories;

use App\Enums\FrameRequestMode;
use App\Models\FrameLink;
use App\Models\FrameRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FrameRequest>
 */
class FrameRequestFactory extends Factory
{
    /**
     * Define the model's default state: an idea of the client's own.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'frame_link_id' => FrameLink::factory(),
            'mode' => FrameRequestMode::Custom,
            'comment' => fake()->sentence(),
            'client_name' => fake()->name(),
            'client_email' => fake()->safeEmail(),
        ];
    }
}
