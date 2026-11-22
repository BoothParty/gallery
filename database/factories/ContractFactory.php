<?php

namespace Database\Factories;

use App\Enums\ContractStatus;
use App\Models\Contract;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    /**
     * Define the model's default state: a draft, as it stands right after
     * the PDF is dropped.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Contrat '.fake()->lastName(),
            'status' => ContractStatus::Draft,
            'documenso_envelope_id' => 'envelope_'.Str::lower(Str::random(16)),
            'documenso_recipient_id' => fake()->unique()->randomNumber(5),
        ];
    }

    /**
     * Sent to the client, waiting for their signature.
     */
    public function sent(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContractStatus::Sent,
            'signer_name' => fake()->name(),
            'signer_email' => fake()->safeEmail(),
            'signing_token' => Str::random(21),
            'sent_at' => now(),
        ]);
    }

    /**
     * Signed by the client.
     */
    public function signed(): static
    {
        return $this->sent()->state(fn (array $attributes) => [
            'status' => ContractStatus::Signed,
            'signed_at' => now(),
        ]);
    }
}
