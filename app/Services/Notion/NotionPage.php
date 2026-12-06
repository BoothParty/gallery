<?php

namespace App\Services\Notion;

use Carbon\CarbonImmutable;

final readonly class NotionPage
{
    public function __construct(
        public string $id,
        public string $title,
        public string $url,
        public ?CarbonImmutable $date = null,
        public ?string $status = null,
        public ?string $clientName = null,
        public ?string $clientEmail = null,
    ) {}

    /**
     * @return array{id: string, title: string, url: string, date: string|null, status: string|null, client_name: string|null, client_email: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'date' => $this->date?->format('Y-m-d'),
            'status' => $this->status,
            'client_name' => $this->clientName,
            'client_email' => $this->clientEmail,
        ];
    }
}
