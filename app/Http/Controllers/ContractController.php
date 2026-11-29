<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Services\Documenso;
use Inertia\Inertia;
use Inertia\Response;

class ContractController extends Controller
{
    /**
     * The client's page, reached through the unguessable uuid. A draft is
     * not theirs to see yet, and a rejected contract has nothing left to do.
     */
    public function show(Contract $contract, Documenso $documenso): Response
    {
        abort_unless(in_array($contract->status, [ContractStatus::Sent, ContractStatus::Signed], true), 404);

        return Inertia::render('party/contract', [
            'contract' => [
                'title' => $contract->title,
                'signed_at' => $contract->signed_at?->toIso8601String(),
                'rental' => $contract->rental,
                'signing_url' => $contract->status === ContractStatus::Sent
                    ? $documenso->signingUrl($contract->signing_token)
                    : null,
            ],
        ]);
    }
}
