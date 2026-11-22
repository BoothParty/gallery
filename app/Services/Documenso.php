<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Thin client over Documenso's v2 envelope API. Every call throws on an
 * error response.
 */
class Documenso
{
    /**
     * Create a draft envelope from the PDF, streamed through without being
     * stored here. Documenso turns the PDF's `{{type, rN}}` placeholders into
     * fields, and creates a placeholder recipient for each `rN` it finds.
     */
    public function createEnvelope(UploadedFile $pdf, string $title): string
    {
        return $this->request()
            ->attach('files', fopen($pdf->getRealPath(), 'r'), $pdf->getClientOriginalName(), ['Content-Type' => 'application/pdf'])
            ->post('envelope/create', [
                'payload' => json_encode(['type' => 'DOCUMENT', 'title' => $title]),
            ])
            ->json('id');
    }

    /**
     * The envelope with its recipients and fields. Field positions and sizes
     * are percentages of the page.
     *
     * @return array<string, mixed>
     */
    public function envelope(string $envelopeId): array
    {
        return $this->request()->get("envelope/{$envelopeId}")->json();
    }

    public function updateRecipient(string $envelopeId, int $recipientId, string $name, string $email): void
    {
        $this->request()->post('envelope/recipient/update-many', [
            'envelopeId' => $envelopeId,
            'data' => [['id' => $recipientId, 'name' => $name, 'email' => $email]],
        ]);
    }

    /**
     * Send the envelope without Documenso's emails: the client signs on our
     * own page, through the embed.
     *
     * @return list<array{id: int, token: string, signingUrl: string}>
     */
    public function distribute(string $envelopeId): array
    {
        return $this->request()->post('envelope/distribute', [
            'envelopeId' => $envelopeId,
            'meta' => ['distributionMethod' => 'NONE'],
        ])->json('recipients');
    }

    public function deleteEnvelope(string $envelopeId): void
    {
        $this->request()->post('envelope/delete', ['envelopeId' => $envelopeId]);
    }

    /**
     * Where an admin places fields by hand. Only members of the token's team
     * can open it.
     *
     * @param  array<string, mixed>  $envelope
     */
    public function editUrl(array $envelope): string
    {
        return rtrim((string) config('services.documenso.url'), '/')."/t/{$envelope['team']['url']}/documents/{$envelope['id']}/edit";
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.documenso.api_url'), '/').'/api/v2')
            ->withHeaders(['Authorization' => config('services.documenso.token')])
            ->acceptJson()
            ->throw();
    }
}
