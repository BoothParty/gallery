<?php

namespace Database\Factories;

use App\Enums\FrameOptionKind;
use App\Models\FrameOption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FrameOption>
 */
class FrameOptionFactory extends Factory
{
    /**
     * Define the model's default state: an event, after the last one of its
     * list.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => FrameOptionKind::Category,
            'label' => Str::ucfirst(fake()->unique()->words(2, true)),
            'hex' => null,
            'position' => fn (array $attributes) => (FrameOption::query()->where('kind', $attributes['kind'])->max('position') ?? -1) + 1,
        ];
    }

    /**
     * An event frames suit.
     */
    public function category(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => FrameOptionKind::Category,
            'hex' => null,
        ]);
    }

    /**
     * A colour, with the hex code of its swatch.
     */
    public function color(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => FrameOptionKind::Color,
            'hex' => fake()->hexColor(),
        ]);
    }

    /**
     * A theme.
     */
    public function theme(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => FrameOptionKind::Theme,
            'hex' => null,
        ]);
    }
}
