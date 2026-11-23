<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContractStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where Documenso reports what the client did with the contract. It sends
 * back the webhook's secret as is, in `X-Documenso-Secret`.
 */
class DocumensoWebhookController extends Controller
{
    /**
     * Sealing ends with one of these two events, once the client has signed
     * every field or turned the contract down.
     */
    private const OUTCOMES = [
        'DOCUMENT_COMPLETED' => ContractStatus::Signed,
        'DOCUMENT_REJECTED' => ContractStatus::Rejected,
    ];

    public function __invoke(Request $request): Response
    {
        $secret = (string) config('services.documenso.webhook_secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Documenso-Secret')), 401);

        $status = self::OUTCOMES[$request->input('event')] ?? null;

        // Envelopes created outside this app share the team's webhook: not ours to track.
        $contract = Contract::query()
            ->where('documenso_envelope_id', $request->input('payload.envelopeId'))
            ->where('status', ContractStatus::Sent)
            ->first();

        if ($status !== null && $contract !== null) {
            $contract->update([
                'status' => $status,
                'signed_at' => $status === ContractStatus::Signed ? $request->date('payload.completedAt') ?? now() : null,
            ]);
        }

        return response()->noContent();
    }
}
