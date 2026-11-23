<?php

use App\Enums\ContractStatus;
use App\Models\Contract;

beforeEach(fn () => config(['services.documenso.webhook_secret' => 'webhook-secret']));

/**
 * The body Documenso posts, trimmed to what the app reads.
 *
 * @return array<string, mixed>
 */
function documensoWebhook(string $event, string $envelopeId, ?string $completedAt = null): array
{
    return [
        'event' => $event,
        'payload' => ['id' => 10, 'envelopeId' => $envelopeId, 'completedAt' => $completedAt],
        'createdAt' => now()->toIso8601String(),
        'webhookEndpoint' => route('api.webhooks.documenso'),
    ];
}

it('marks the contract signed once Documenso completes it', function () {
    $contract = Contract::factory()->sent()->create();

    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook('DOCUMENT_COMPLETED', $contract->documenso_envelope_id, '2026-06-01T08:00:00.000Z'),
        ['X-Documenso-Secret' => 'webhook-secret'],
    )->assertNoContent();

    expect($contract->fresh())
        ->status->toBe(ContractStatus::Signed)
        ->signed_at->toIso8601String()->toBe('2026-06-01T08:00:00+00:00');
});

it('marks the contract rejected when the client turns it down', function () {
    $contract = Contract::factory()->sent()->create();

    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook('DOCUMENT_REJECTED', $contract->documenso_envelope_id),
        ['X-Documenso-Secret' => 'webhook-secret'],
    )->assertNoContent();

    expect($contract->fresh())
        ->status->toBe(ContractStatus::Rejected)
        ->signed_at->toBeNull();
});

it('acknowledges events it has no use for without touching the contract', function (string $event, ContractStatus $status) {
    $contract = Contract::factory()->sent()->create(['status' => $status]);

    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook($event, $contract->documenso_envelope_id),
        ['X-Documenso-Secret' => 'webhook-secret'],
    )->assertNoContent();

    expect($contract->fresh()->status)->toBe($status);
})->with([
    'another event' => ['DOCUMENT_OPENED', ContractStatus::Sent],
    'a draft' => ['DOCUMENT_COMPLETED', ContractStatus::Draft],
    'a contract already rejected' => ['DOCUMENT_COMPLETED', ContractStatus::Rejected],
]);

it('acknowledges envelopes created outside the app', function () {
    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook('DOCUMENT_COMPLETED', 'envelope_unknown'),
        ['X-Documenso-Secret' => 'webhook-secret'],
    )->assertNoContent();
});

it('turns down a call without the right secret', function (?string $secret) {
    $contract = Contract::factory()->sent()->create();

    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook('DOCUMENT_COMPLETED', $contract->documenso_envelope_id),
        array_filter(['X-Documenso-Secret' => $secret]),
    )->assertUnauthorized();

    expect($contract->fresh()->status)->toBe(ContractStatus::Sent);
})->with(['missing' => null, 'wrong' => 'guess']);

it('turns everything down while no secret is configured', function () {
    config(['services.documenso.webhook_secret' => null]);

    $this->postJson(
        route('api.webhooks.documenso'),
        documensoWebhook('DOCUMENT_COMPLETED', 'envelope_unknown'),
        ['X-Documenso-Secret' => ''],
    )->assertUnauthorized();
});
