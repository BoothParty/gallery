<?php

namespace Database\Factories;

use App\Enums\PartyKind;
use App\Models\Party;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'display_name' => null,
            'description' => null,
            'banner_path' => null,
            'banner_position_x' => 50,
            'banner_position_y' => 50,
            'banner_zoom' => 1,
            'user_id' => null,
            'expire_at' => null,
        ];
    }

    public function withOwner(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => User::factory(),
        ]);
    }

    public function withBanner(): static
    {
        return $this->state(fn (array $attributes) => [
            'banner_path' => 'banners/'.fake()->uuid().'.jpg',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expire_at' => now()->subDay(),
        ]);
    }

    public function expiresAt(Carbon $date): static
    {
        return $this->state(fn (array $attributes) => [
            'expire_at' => $date,
        ]);
    }

    public function transfer(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => PartyKind::Transfer,
            'name' => fake()->uuid(),
            'display_name' => fake()->words(2, true),
        ]);
    }
}
