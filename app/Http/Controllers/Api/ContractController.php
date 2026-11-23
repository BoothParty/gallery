<?php

namespace App\Http\Controllers\Api;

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
    public function index(): AnonymousResourceCollection
    {
        return ContractResource::collection(Contract::query()->latest()->latest('id')->get());
    }

    /**
     * Drafts the PDF in Documenso and answers with what it detected, the
     * same review the admin sees. Given the client too, the contract goes
     * straight out; should the PDF not allow it, the draft stays, to be fixed
     * in Documenso then sent through `send`.
     */
    public function store(StoreContractRequest $request, ContractSignature $contractSignature): JsonResponse
    {
        $contract = $contractSignature->draft($request->file('pdf'), $request->user());

        if ($request->filled('signer_email')) {
            try {
                $contractSignature->send($contract, $request->validated('signer_name'), $request->validated('signer_email'));
            } catch (ValidationException $exception) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                    'data' => ContractResource::make($contract)->resolve(),
                ], 422);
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

    public function send(SendContractRequest $request, Contract $contract, ContractSignature $contractSignature): ContractResource
    {
        $contractSignature->send($contract, $request->validated('signer_name'), $request->validated('signer_email'));

        return ContractResource::make($contract);
    }

    public function destroy(Contract $contract, ContractSignature $contractSignature): Response
    {
        $contractSignature->discard($contract);

        return response()->noContent();
    }
}
