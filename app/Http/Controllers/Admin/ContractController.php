<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendContractRequest;
use App\Http\Requests\StoreContractRequest;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Services\AdminDashboardDataService;
use App\Services\ContractSignature;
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
            // The Notion link stays out of ContractResource, which the public API shares.
            'rows' => Contract::query()->with('notionLink')->latest()->latest('id')->get()
                ->map(fn (Contract $contract): array => [
                    ...ContractResource::make($contract)->resolve(),
                    'notion_link' => $contract->notionLinkData(),
                ]),
            'notion_enabled' => filled(config('services.notion.token')),
        ]);
    }

    /**
     * Answered in JSON: the drop zone posts the PDF with fetch and stays on
     * the page.
     */
    public function store(StoreContractRequest $request, ContractSignature $contractSignature): JsonResponse
    {
        $contract = $contractSignature->draft($request->file('pdf'), $request->user());

        return response()->json(['id' => $contract->id, 'title' => $contract->title], 201);
    }

    /**
     * The draft as Documenso holds it, read afresh on every call: the admin
     * may have just placed fields by hand.
     */
    public function review(Contract $contract, ContractSignature $contractSignature): JsonResponse
    {
        return response()->json($contractSignature->review($contract));
    }

    public function send(SendContractRequest $request, Contract $contract, ContractSignature $contractSignature): JsonResponse
    {
        $contractSignature->send($contract, $request->validated('signer_name'), $request->validated('signer_email'));

        return response()->json(['id' => $contract->id, 'status' => $contract->status->value]);
    }

    public function destroy(Contract $contract, ContractSignature $contractSignature): RedirectResponse
    {
        $contractSignature->discard($contract);

        return to_route('admin.contracts.index');
    }
}
