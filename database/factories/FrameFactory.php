<?php

namespace Database\Factories;

use App\Enums\FrameCategory;
use App\Enums\FrameColor;
use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameTheme;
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
            'color' => fake()->randomElement(FrameColor::cases()),
            'theme' => fake()->randomElement(FrameTheme::cases()),
            'canva_design_id' => $designId,
            'canva_title' => $title,
            'canva_edit_url' => "https://www.canva.com/design/{$designId}/edit",
            'canva_updated_at' => now()->subDays(3),
        ];
    }

    /**
     * As found in Canva: no colour and no theme yet.
     */
    public function unclassified(): static
    {
        return $this->state(fn (array $attributes) => [
            'color' => null,
            'theme' => null,
        ]);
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
     * With two pages: the one-photo background, then the four-photo one.
     */
    public function withPages(): static
    {
        return $this->afterCreating(function (Frame $frame) {
            [$single, $quad] = FramePage::factory()->for($frame)->count(2)
                ->sequence(['position' => 0], ['position' => 1])
                ->create();

            $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $single);
            $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $quad);
        });
    }
}
