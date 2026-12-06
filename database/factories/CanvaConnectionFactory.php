<?php

namespace Database\Factories;

use App\Models\CanvaConnection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CanvaConnection>
 */
class CanvaConnectionFactory extends Factory
{
    /**
     * Define the model's default state: freshly connected, the access token
     * good for four hours.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'access_token' => 'at-'.Str::random(20),
            'refresh_token' => 'rt-'.Str::random(20),
            'expires_at' => now()->addHours(4),
        ];
    }
}
