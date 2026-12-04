<?php

namespace Database\Factories;

use App\Enums\FrameOrientation;
use App\Models\FrameLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FrameLink>
 */
class FrameLinkFactory extends Factory
{
    /**
     * Define the model's default state: a link just created, never visited.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_name' => fake()->name(),
            'client_email' => fake()->safeEmail(),
            'orientation' => fake()->randomElement(FrameOrientation::cases()),
        ];
    }
}
