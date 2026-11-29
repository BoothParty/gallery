<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DocumensoException;
use App\Http\Controllers\Concerns\ResolvesNotionPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendContractRequest;
use App\Http\Requests\StoreContractRequest;
use App\Http\Resources\ContractResource;
use App\Models\Contract;
use App\Services\ContractSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ContractController extends Controller
{
    use ResolvesNotionPages;

    public function index(): AnonymousResourceCollection
    {
        return ContractResource::collection(Contract::query()->with('notionLink')->latest()->latest('id')->get());
    }

    /**
     * Drafts the PDF in Documenso and answers with what it detected, the
     * same review the admin sees. Given the client too, the contract goes
     * straight out; should the PDF not allow it, or Documenso fail midway,
     * the draft stays and comes back in `data`, to be sent through `send`.
     *
     * The Notion page is read before Documenso is called, so a page that
     * cannot be found leaves nothing behind.
     */
    public function store(StoreContractRequest $request, ContractSignature $contractSignature): JsonResponse
    {
        $notionPage = $this->resolveNotionPage($request->validated('notion_page_id'), 'notion_page_id');

        $contract = $contractSignature->draft($request->file('pdf'), $request->user());

        if ($notionPage !== null) {
            $contract->linkNotionPage($notionPage);
        }

        if ($request->filled('signer_email')) {
            try {
                $contractSignature->send($contract, $request->validated('signer_name'), $request->validated('signer_email'));
            } catch (ValidationException $exception) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                    'data' => ContractResource::make($contract->refresh())->resolve(),
                ], 422);
            } catch (DocumensoException $exception) {
                // The draft exists by now: the caller gets it, to send it again rather than drop a duplicate.
                return response()->json([
                    'message' => $exception->getMessage(),
                    'data' => ContractResource::make($contract->refresh())->resolve(),
                ], 502);
            }
        }

        return ContractResource::make($contract)
            ->additional(['review' => $contractSignature->review($contract)])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Contract $contract): ContractResource
    {
        return ContractResource::make($contract);
    }

    /**
     * Sends a draft to its client. A Notion page given along replaces the
     * current link before the send, which keeps that page's rental on the
     * contract; without one, the current link stays.
     */
    public function send(SendContractRequest $request, Contract $contract, ContractSignature $contractSignature): ContractResource
    {
        $notionPage = $this->resolveNotionPage($request->validated('notion_page_id'), 'notion_page_id');

        if ($notionPage !== null) {
            $contract->linkNotionPage($notionPage);
        }

        $contractSignature->send($contract, $request->validated('signer_name'), $request->validated('signer_email'));

        return ContractResource::make($contract);
    }

    public function destroy(Contract $contract, ContractSignature $contractSignature): Response
    {
        $contractSignature->discard($contract);

        return response()->noContent();
    }
}
