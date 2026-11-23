<?php

namespace App\Services;

use App\Exceptions\DocumensoException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Thin client over Documenso's v2 envelope API. Every call throws a
 * DocumensoException on an error response, or when Documenso does not answer.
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
        return $this->call(fn (PendingRequest $request) => $request
            ->attach('files', fopen($pdf->getRealPath(), 'r'), $pdf->getClientOriginalName(), ['Content-Type' => 'application/pdf'])
            ->post('envelope/create', [
                'payload' => json_encode(['type' => 'DOCUMENT', 'title' => $title]),
            ]))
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
        return $this->call(fn (PendingRequest $request) => $request->get("envelope/{$envelopeId}"))->json();
    }

    public function updateRecipient(string $envelopeId, int $recipientId, string $name, string $email): void
    {
        $this->call(fn (PendingRequest $request) => $request->post('envelope/recipient/update-many', [
            'envelopeId' => $envelopeId,
            'data' => [['id' => $recipientId, 'name' => $name, 'email' => $email]],
        ]));
    }

    /**
     * Send the envelope without Documenso's emails: the client signs on our
     * own page, through the embed.
     *
     * @return list<array{id: int, token: string, signingUrl: string}>
     */
    public function distribute(string $envelopeId): array
    {
        return $this->call(fn (PendingRequest $request) => $request->post('envelope/distribute', [
            'envelopeId' => $envelopeId,
            'meta' => ['distributionMethod' => 'NONE'],
        ]))->json('recipients');
    }

    public function deleteEnvelope(string $envelopeId): void
    {
        $this->call(fn (PendingRequest $request) => $request->post('envelope/delete', ['envelopeId' => $envelopeId]));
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

    /**
     * The client's signing screen, framed in our own page.
     */
    public function signingUrl(string $token): string
    {
        return rtrim((string) config('services.documenso.url'), '/')."/embed/sign/{$token}";
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     */
    private function call(Closure $send): Response
    {
        $request = Http::baseUrl(rtrim((string) config('services.documenso.api_url'), '/').'/api/v2')
            ->withHeaders(['Authorization' => config('services.documenso.token')])
            ->acceptJson()
            ->throw();

        try {
            return $send($request);
        } catch (RequestException|ConnectionException $exception) {
            throw DocumensoException::from($exception);
        }
    }
}
