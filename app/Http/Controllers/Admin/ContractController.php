<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContractRequest;
use App\Models\Contract;
use App\Services\AdminDashboardDataService;
use App\Services\ContractSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContractController extends Controller
{
    public function index(AdminDashboardDataService $adminDashboardDataService): Response
    {
        return Inertia::render('admin/contracts/index', [
            ...$adminDashboardDataService->sidebarData(),
            'rows' => Contract::query()
                ->latest()
                ->latest('id')
                ->get()
                ->map(fn (Contract $contract): array => [
                    'id' => $contract->id,
                    'title' => $contract->title,
                    'status' => $contract->status->value,
                    'signer_name' => $contract->signer_name,
                    'signer_email' => $contract->signer_email,
                    'created_at' => $contract->created_at?->toIso8601String(),
                    'sent_at' => $contract->sent_at?->toIso8601String(),
                    'signed_at' => $contract->signed_at?->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Answered in JSON: the drop zone posts the PDF with fetch and stays on
     * the page.
     */
    public function store(StoreContractRequest $request, ContractSignature $contractSignature): JsonResponse
    {
        try {
            $contract = $contractSignature->draft($request->file('pdf'), $request->user());
        } catch (RequestException|ConnectionException $exception) {
            report($exception);

            return response()->json(['message' => 'Documenso could not take this PDF. Try again in a moment.'], 502);
        }

        return response()->json(['id' => $contract->id, 'title' => $contract->title], 201);
    }

    public function destroy(Contract $contract, ContractSignature $contractSignature): RedirectResponse
    {
        $contractSignature->discard($contract);

        return to_route('admin.contracts.index');
    }
}
