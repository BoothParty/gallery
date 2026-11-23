<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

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

    public function __construct(
        private readonly Documenso $documenso,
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
     * The recipient is read again at this point rather than at the drop: the
     * draft may have been edited in Documenso since.
     *
     * @throws ValidationException when the contract is not a draft, or its
     *                             envelope has no single client to sign it.
     */
    public function send(Contract $contract, string $signerName, string $signerEmail): void
    {
        if ($contract->status !== ContractStatus::Draft) {
            throw ValidationException::withMessages([
                'contract' => 'Ce contrat a déjà été envoyé.',
            ]);
        }

        $envelopeId = $contract->documenso_envelope_id;
        $recipient = $this->soleSigner($this->documenso->envelope($envelopeId));

        $this->documenso->updateRecipient($envelopeId, $recipient['id'], $signerName, $signerEmail);

        $sent = collect($this->documenso->distribute($envelopeId))->firstWhere('id', $recipient['id']);

        $contract->update([
            'status' => ContractStatus::Sent,
            'documenso_recipient_id' => $recipient['id'],
            'signer_name' => $signerName,
            'signer_email' => $signerEmail,
            'signing_token' => $sent['token'],
            'sent_at' => now(),
        ]);
    }

    /**
     * Drop the contract along with its envelope. An envelope already gone
     * from Documenso does not hold the contract back.
     */
    public function discard(Contract $contract): void
    {
        try {
            $this->documenso->deleteEnvelope($contract->documenso_envelope_id);
        } catch (RequestException $exception) {
            if ($exception->response->notFound() === false) {
                throw $exception;
            }
        }

        $contract->delete();
    }

    /**
     * @param  array<string, mixed>  $envelope
     * @return array{id: int}
     *
     * @throws ValidationException
     */
    private function soleSigner(array $envelope): array
    {
        $recipients = $envelope['recipients'];

        if (count($recipients) !== 1) {
            throw ValidationException::withMessages([
                'contract' => 'Le contrat doit prévoir un seul signataire, le client : '.count($recipients).' trouvé(s).',
            ]);
        }

        $recipient = $recipients[0];

        $canSign = collect($envelope['fields'])->contains(
            fn (array $field): bool => $field['recipientId'] === $recipient['id']
                && in_array($field['type'], self::SIGNATURE_FIELDS, true),
        );

        if (! $canSign) {
            throw ValidationException::withMessages([
                'contract' => "Aucun champ signature n'est prévu pour le client.",
            ]);
        }

        return $recipient;
    }
}
