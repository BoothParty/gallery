<?php

namespace App\Http\Resources;

use App\Enums\ContractStatus;
use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contract
 */
class ContractResource extends JsonResource
{
    /**
     * The signing token stays out: the client reaches it through
     * `signing_page_url`, once the contract is sent.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => $this->status->value,
            'signer_name' => $this->signer_name,
            'signer_email' => $this->signer_email,
            'signing_page_url' => $this->status === ContractStatus::Draft ? null : route('contracts.show', $this->uuid),
            'created_at' => $this->created_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'signed_at' => $this->signed_at?->toIso8601String(),
        ];
    }
}
