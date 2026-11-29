<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Exceptions\DocumensoException;
use App\Models\Contract;
use App\Models\User;
use App\Services\Notion\NotionPages;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Puts a contract up for signature in two steps: a Documenso draft as soon
 * as the PDF is dropped, so its fields can be reviewed, then the send once
 * the client's name and email are known.
 */
class ContractSignature
{
    /**
     * Field types the client can sign with. Placeholders only yield the
     * first; the second comes from fields placed by hand in Documenso.
     */
    private const SIGNATURE_FIELDS = ['SIGNATURE', 'FREE_SIGNATURE'];

    /** The address Documenso gives the recipients it creates from `rN` placeholders. */
    private const PLACEHOLDER_EMAIL = '/^recipient\.\d+@documenso\.com$/';

    public function __construct(
        private readonly Documenso $documenso,
        private readonly NotionPages $notionPages,
    ) {}

    public function draft(UploadedFile $pdf, ?User $user): Contract
    {
        $title = pathinfo($pdf->getClientOriginalName(), PATHINFO_FILENAME);

        return Contract::query()->create([
            'user_id' => $user?->id,
            'title' => $title,
            'documenso_envelope_id' => $this->documenso->createEnvelope($pdf, $title),
        ]);
    }

    /**
     * What the draft holds, for the admin to check before sending: its
     * signers with their fields in reading order, and whatever stands in the
     * way of the send.
     *
     * @return array{
     *     title: string,
     *     edit_url: string,
     *     signers: list<array{id: int, name: ?string, email: ?string, fields: list<array{type: string, label: ?string, page: int, required: bool, read_only: bool}>}>,
     *     issues: list<string>,
     * }
     */
    public function review(Contract $contract): array
    {
        $envelope = $this->documenso->envelope($contract->documenso_envelope_id);
        $fields = collect($envelope['fields'])->sortBy([['page', 'asc'], ['positionY', 'asc'], ['positionX', 'asc']]);

        return [
            'title' => $contract->title,
            'edit_url' => $this->documenso->editUrl($envelope),
            'signers' => collect($envelope['recipients'])->map(function (array $recipient) use ($fields): array {
                $placeholder = preg_match(self::PLACEHOLDER_EMAIL, $recipient['email']) === 1;

                return [
                    'id' => $recipient['id'],
                    'name' => $placeholder ? null : $recipient['name'],
                    'email' => $placeholder ? null : $recipient['email'],
                    'fields' => $fields->where('recipientId', $recipient['id'])->map(fn (array $field): array => [
                        'type' => $field['type'],
                        'label' => $field['fieldMeta']['label'] ?? null,
                        'page' => $field['page'],
                        'required' => (bool) ($field['fieldMeta']['required'] ?? false),
                        'read_only' => (bool) ($field['fieldMeta']['readOnly'] ?? false),
                    ])->values()->all(),
                ];
            })->values()->all(),
            'issues' => $this->issues($envelope),
        ];
    }

    /**
     * The recipient is read again at this point rather than at the drop: the
     * draft may have been edited in Documenso since. So is the rental of its
     * Notion page, kept on the contract as the client is sent it: a sent
     * contract does not change any more, its recap neither.
     *
     * @throws ValidationException when the contract is not a draft, its
     *                             envelope has no single client to sign it,
     *                             or its rental cannot be read.
     */
    public function send(Contract $contract, string $signerName, string $signerEmail): void
    {
        if ($contract->status !== ContractStatus::Draft) {
            throw ValidationException::withMessages([
                'contract' => 'This contract has already been sent.',
            ]);
        }

        $rental = $this->rental($contract);
        $envelopeId = $contract->documenso_envelope_id;
        $envelope = $this->documenso->envelope($envelopeId);
        $issues = $this->issues($envelope);

        if ($issues !== []) {
            throw ValidationException::withMessages(['contract' => $issues]);
        }

        $recipientId = $envelope['recipients'][0]['id'];

        $this->documenso->updateRecipient($envelopeId, $recipientId, $signerName, $signerEmail);

        $sent = collect($this->documenso->distribute($envelopeId))->firstWhere('id', $recipientId);
        // The envelope is out already: should the answer lack the token, it is read back rather than left behind.
        $token = $sent['token'] ?? collect($this->documenso->envelope($envelopeId)['recipients'])->firstWhere('id', $recipientId)['token'];

        $contract->update([
            'status' => ContractStatus::Sent,
            'documenso_recipient_id' => $recipientId,
            'signer_name' => $signerName,
            'signer_email' => $signerEmail,
            'signing_token' => $token,
            'rental' => $rental,
            'sent_at' => now(),
        ]);
    }

    /**
     * @return array{date: ?string, offer: ?string, printing: bool, prints: ?int, options: list<string>}|null
     *
     * @throws ValidationException when Notion cannot be read: the recap would be lost for good.
     */
    private function rental(Contract $contract): ?array
    {
        if ($contract->notionLink === null || blank(config('services.notion.token'))) {
            return null;
        }

        try {
            return $this->notionPages->rental($contract->notionLink->page_id);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'contract' => 'The rental could not be read from Notion, try again in a moment.',
            ]);
        }
    }

    /**
     * Drop the contract along with its envelope. An envelope already gone
     * from Documenso does not hold the contract back.
     *
     * @throws ValidationException when the contract is signed: Documenso
     *                             holds the only copy of the signed PDF.
     */
    public function discard(Contract $contract): void
    {
        if ($contract->status === ContractStatus::Signed) {
            throw ValidationException::withMessages([
                'contract' => 'A signed contract cannot be deleted: Documenso holds its only copy.',
            ]);
        }

        try {
            $this->documenso->deleteEnvelope($contract->documenso_envelope_id);
        } catch (DocumensoException $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }

        $contract->delete();
    }

    /**
     * What keeps the envelope from going to the client: only the client
     * signs, so it needs exactly one signer, with a signature field.
     *
     * @param  array<string, mixed>  $envelope
     * @return list<string>
     */
    private function issues(array $envelope): array
    {
        $recipients = $envelope['recipients'];

        if ($recipients === []) {
            return ['No placeholder was found in the PDF: place the client\'s fields in Documenso.'];
        }

        if (count($recipients) > 1) {
            return ['The PDF plans '.count($recipients).' signers, but only the client signs: remove the others in Documenso.'];
        }

        $canSign = collect($envelope['fields'])->contains(
            fn (array $field): bool => $field['recipientId'] === $recipients[0]['id']
                && in_array($field['type'], self::SIGNATURE_FIELDS, true),
        );

        return $canSign ? [] : ['The client has no signature field: add one in Documenso.'];
    }
}
