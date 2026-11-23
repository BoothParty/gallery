<?php

use App\Enums\ContractStatus;
use App\Exceptions\DocumensoException;
use App\Models\Contract;
use App\Models\User;
use App\Services\ContractSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

const DOCUMENSO_API = 'http://documenso.test/api/v2/';

beforeEach(function () {
    config([
        'services.documenso.api_url' => 'http://documenso.test',
        'services.documenso.token' => 'api_test',
    ]);
});

// ── Draft ─────────────────────────────────────────────────────────────────────

it('drafts an envelope from the dropped PDF without keeping the file', function () {
    Http::fake([DOCUMENSO_API.'envelope/create' => Http::response(['id' => 'envelope_abc'])]);
    $user = User::factory()->create();

    $contract = app(ContractSignature::class)->draft(UploadedFile::fake()->create('contrat-martin.pdf', 120, 'application/pdf'), $user);

    expect($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->title)->toBe('contrat-martin')
        ->and($contract->documenso_envelope_id)->toBe('envelope_abc')
        ->and($contract->user_id)->toBe($user->id);

    Http::assertSent(fn (Request $request) => $request->url() === DOCUMENSO_API.'envelope/create'
        && $request->hasHeader('Authorization', 'api_test')
        && $request->isMultipart()
        && collect($request->data())->contains(fn (array $part) => $part['name'] === 'files' && $part['filename'] === 'contrat-martin.pdf')
        && collect($request->data())->contains(fn (array $part) => $part['name'] === 'payload'
            && json_decode($part['contents'], true) === ['type' => 'DOCUMENT', 'title' => 'contrat-martin']));
});

it('records nothing when Documenso refuses the PDF', function () {
    Http::fake([DOCUMENSO_API.'envelope/create' => Http::response(['message' => 'Invalid PDF'], 400)]);

    expect(fn () => app(ContractSignature::class)->draft(UploadedFile::fake()->create('contrat.pdf', 10), null))
        ->toThrow(DocumensoException::class);

    expect(Contract::query()->count())->toBe(0);
});

// ── Send ──────────────────────────────────────────────────────────────────────

it('sends the draft to the client and keeps their signing token', function () {
    Http::fake([
        DOCUMENSO_API.'envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]])),
        DOCUMENSO_API.'envelope/recipient/update-many' => Http::response(['data' => []]),
        DOCUMENSO_API.'envelope/distribute' => Http::response([
            'success' => true,
            'id' => 'envelope_abc',
            'recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f', 'signingUrl' => 'http://documenso.test/sign/Q_Sc1-UNzzUgFDXSosf7f']],
        ]),
    ]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    app(ContractSignature::class)->send($contract, 'Camille Martin', 'camille@example.com');

    $contract->refresh();

    expect($contract->status)->toBe(ContractStatus::Sent)
        ->and($contract->documenso_recipient_id)->toBe(7)
        ->and($contract->signer_name)->toBe('Camille Martin')
        ->and($contract->signer_email)->toBe('camille@example.com')
        ->and($contract->signing_token)->toBe('Q_Sc1-UNzzUgFDXSosf7f')
        ->and($contract->sent_at)->not->toBeNull();

    Http::assertSent(fn (Request $request) => $request->url() === DOCUMENSO_API.'envelope/recipient/update-many'
        && $request['data'] === [['id' => 7, 'name' => 'Camille Martin', 'email' => 'camille@example.com']]);
    Http::assertSent(fn (Request $request) => $request->url() === DOCUMENSO_API.'envelope/distribute'
        && $request['meta'] === ['distributionMethod' => 'NONE']);
});

it('refuses to send an envelope that has no single client to sign it', function (array $envelope, string $message) {
    Http::fake([DOCUMENSO_API.'envelope/envelope_abc' => Http::response($envelope)]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    expect(fn () => app(ContractSignature::class)->send($contract, 'Camille Martin', 'camille@example.com'))
        ->toThrow(ValidationException::class, $message);

    expect($contract->fresh()->status)->toBe(ContractStatus::Draft);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'envelope/distribute'));
})->with([
    'no recipient' => [documensoEnvelope([]), 'No placeholder was found'],
    'two recipients' => [documensoEnvelope([7 => [['type' => 'SIGNATURE']], 8 => []]), 'plans 2 signers'],
    'no signature field' => [documensoEnvelope([7 => [['type' => 'NAME']]]), 'no signature field'],
]);

it('refuses to send a contract twice', function () {
    Http::fake();
    $contract = Contract::factory()->sent()->create();

    expect(fn () => app(ContractSignature::class)->send($contract, 'Camille Martin', 'camille@example.com'))
        ->toThrow(ValidationException::class, 'already been sent');

    Http::assertNothingSent();
});

// ── Review ────────────────────────────────────────────────────────────────────

it('reviews the draft with its fields in reading order and the editor link', function () {
    config(['services.documenso.url' => 'http://documenso.public']);
    Http::fake([DOCUMENSO_API.'envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [
        ['type' => 'SIGNATURE', 'page' => 2, 'positionY' => 24.5],
        ['type' => 'TEXT', 'page' => 1, 'positionY' => 25.2, 'fieldMeta' => ['label' => 'Téléphone', 'required' => true]],
        ['type' => 'NAME', 'page' => 1, 'positionY' => 19.3],
        ['type' => 'TEXT', 'page' => 1, 'positionY' => 40, 'fieldMeta' => ['readOnly' => true, 'text' => 'BP-2026-0612']],
    ]]))]);
    $contract = Contract::factory()->create(['title' => 'contrat-martin', 'documenso_envelope_id' => 'envelope_abc']);

    expect(app(ContractSignature::class)->review($contract))->toBe([
        'title' => 'contrat-martin',
        'edit_url' => 'http://documenso.public/t/boothparty/documents/envelope_abc/edit',
        'signers' => [[
            'id' => 7,
            'name' => null,
            'email' => null,
            'fields' => [
                ['type' => 'NAME', 'label' => null, 'page' => 1, 'required' => false, 'read_only' => false],
                ['type' => 'TEXT', 'label' => 'Téléphone', 'page' => 1, 'required' => true, 'read_only' => false],
                ['type' => 'TEXT', 'label' => null, 'page' => 1, 'required' => false, 'read_only' => true],
                ['type' => 'SIGNATURE', 'label' => null, 'page' => 2, 'required' => false, 'read_only' => false],
            ],
        ]],
        'issues' => [],
    ]);
});

it('keeps a signer set by hand in Documenso and flags what blocks the send', function () {
    $envelope = documensoEnvelope([7 => [['type' => 'NAME']]]);
    $envelope['recipients'][0] = ['id' => 7, 'name' => 'Camille Martin', 'email' => 'camille@example.com'];
    Http::fake([DOCUMENSO_API.'envelope/envelope_abc' => Http::response($envelope)]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $review = app(ContractSignature::class)->review($contract);

    expect($review['signers'][0])->toMatchArray(['name' => 'Camille Martin', 'email' => 'camille@example.com'])
        ->and($review['issues'])->toBe(['The client has no signature field: add one in Documenso.']);
});

// ── Discard ───────────────────────────────────────────────────────────────────

it('discards the contract along with its envelope', function () {
    Http::fake([DOCUMENSO_API.'envelope/delete' => Http::response(['success' => true])]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    app(ContractSignature::class)->discard($contract);

    expect(Contract::query()->count())->toBe(0);
    Http::assertSent(fn (Request $request) => $request['envelopeId'] === 'envelope_abc');
});

it('discards the contract when its envelope is already gone from Documenso', function () {
    Http::fake([DOCUMENSO_API.'envelope/delete' => Http::response(['message' => 'Envelope could not be found'], 404)]);
    $contract = Contract::factory()->create();

    app(ContractSignature::class)->discard($contract);

    expect(Contract::query()->count())->toBe(0);
});

it('keeps the contract when Documenso fails to delete its envelope', function () {
    Http::fake([DOCUMENSO_API.'envelope/delete' => Http::response([], 500)]);
    $contract = Contract::factory()->create();

    expect(fn () => app(ContractSignature::class)->discard($contract))->toThrow(DocumensoException::class);

    expect(Contract::query()->count())->toBe(1);
});

it('never deletes a signed contract, whose only copy Documenso holds', function () {
    Http::fake();
    $contract = Contract::factory()->signed()->create();

    expect(fn () => app(ContractSignature::class)->discard($contract))->toThrow(ValidationException::class);

    expect(Contract::query()->count())->toBe(1);
    Http::assertNothingSent();
});

it('reads the signing token back when the send answers without it', function () {
    $envelope = documensoEnvelope([7 => [['type' => 'SIGNATURE']]]);
    Http::fake([
        DOCUMENSO_API.'envelope/envelope_abc' => Http::sequence()
            ->push($envelope)
            ->push([...$envelope, 'recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f', 'email' => 'camille@example.com']]]),
        DOCUMENSO_API.'envelope/recipient/update-many' => Http::response(['data' => []]),
        DOCUMENSO_API.'envelope/distribute' => Http::response(['success' => true, 'recipients' => []]),
    ]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    app(ContractSignature::class)->send($contract, 'Camille Martin', 'camille@example.com');

    expect($contract->fresh())
        ->status->toBe(ContractStatus::Sent)
        ->signing_token->toBe('Q_Sc1-UNzzUgFDXSosf7f');
});
