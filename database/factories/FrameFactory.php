<?php

namespace Database\Factories;

use App\Enums\FrameCategory;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Frame>
 */
class FrameFactory extends Factory
{
    /**
     * Define the model's default state: a portrait design just found in
     * Canva, waiting for review.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $designId = 'DAG'.Str::random(8);
        $title = 'Cadre '.fake()->words(2, true);

        return [
            'name' => Str::ucfirst(fake()->words(2, true)),
            'status' => FrameStatus::Pending,
            'orientation' => FrameOrientation::Portrait,
            'width' => 1200,
            'height' => 1800,
            'categories' => [fake()->randomElement(FrameCategory::cases())],
            'canva_design_id' => $designId,
            'canva_title' => $title,
            'canva_edit_url' => "https://www.canva.com/design/{$designId}/edit",
            'canva_updated_at' => now()->subDays(3),
        ];
    }

    /**
     * In the library.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => FrameStatus::Published,
            'published_at' => now(),
        ]);
    }

    /**
     * Set aside.
     */
    public function ignored(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => FrameStatus::Ignored,
        ]);
    }

    /**
     * Hidden from clients.
     */
    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => [
            'hidden_at' => now(),
        ]);
    }

    /**
     * Printed sideways.
     */
    public function landscape(): static
    {
        return $this->state(fn (array $attributes) => [
            'orientation' => FrameOrientation::Landscape,
            'width' => 1800,
            'height' => 1200,
        ]);
    }

    /**
     * With a one-photo page and a four-photo page, both mapped.
     */
    public function withPages(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            FramePage::factory()->for($frame)->create([
                'position' => 0,
                'photo_slots' => 1,
                'variant' => FrameVariant::Single,
            ]);
            FramePage::factory()->for($frame)->create([
                'position' => 1,
                'photo_slots' => 4,
                'variant' => FrameVariant::Quad,
            ]);
        });
    }
}
