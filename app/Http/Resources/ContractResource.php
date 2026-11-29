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
            // The page answers 404 for a draft or a rejected contract.
            'signing_page_url' => in_array($this->status, [ContractStatus::Sent, ContractStatus::Signed], true)
                ? route('contracts.show', $this->uuid)
                : null,
            /** @var array{id: string, title: string, url: string}|null The rental's row in Notion, when linked. */
            'notion_page' => $this->notionLink === null ? null : [
                'id' => $this->notionLink->page_id,
                'title' => $this->notionLink->title,
                'url' => $this->notionLink->url,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'signed_at' => $this->signed_at?->toIso8601String(),
        ];
    }
}
