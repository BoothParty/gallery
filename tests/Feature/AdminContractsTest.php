<?php

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    config([
        'services.documenso.api_url' => 'http://documenso.test',
        'services.documenso.token' => 'api_test',
    ]);
});

it('lists contracts newest first, with their signer and status', function () {
    $older = Contract::factory()->signed()->create(['created_at' => now()->subDay()]);
    $newer = Contract::factory()->create(['title' => 'Contrat Martin']);

    $this->get(route('admin.contracts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/contracts/index')
            ->has('rows', 2)
            ->where('rows.0.id', $newer->id)
            ->where('rows.0.title', 'Contrat Martin')
            ->where('rows.0.status', 'draft')
            ->where('rows.0.signer_name', null)
            ->where('rows.1.id', $older->id)
            ->where('rows.1.status', 'signed')
            ->where('rows.1.signer_email', $older->signer_email)
            ->missing('rows.1.signing_token')
            ->has('parties')
        );
});

it('drafts the dropped PDF in Documenso', function () {
    Http::fake(['documenso.test/api/v2/envelope/create' => Http::response(['id' => 'envelope_abc'])]);

    $this->post(route('admin.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat-martin.pdf', 120, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJson(['title' => 'contrat-martin']);

    $contract = Contract::query()->sole();

    expect($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->documenso_envelope_id)->toBe('envelope_abc')
        ->and($contract->user_id)->toBe($this->user->id);
});

it('refuses anything but a PDF without calling Documenso', function () {
    Http::fake();

    $this->post(route('admin.contracts.store'), [
        'pdf' => UploadedFile::fake()->image('contrat.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['pdf' => 'The contract must be a PDF.']);

    Http::assertNothingSent();
});

it('answers with a readable error when Documenso is unavailable', function () {
    Http::fake(['documenso.test/*' => Http::response([], 500)]);

    $this->post(route('admin.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertStatus(502)
        ->assertJson(['message' => 'Documenso could not take this PDF. Try again in a moment.']);

    expect(Contract::query()->count())->toBe(0);
});

it('deletes a contract along with its envelope', function () {
    Http::fake(['documenso.test/api/v2/envelope/delete' => Http::response(['success' => true])]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->delete(route('admin.contracts.destroy', $contract))
        ->assertRedirect(route('admin.contracts.index'));

    expect(Contract::query()->count())->toBe(0);
    Http::assertSent(fn (Request $request) => $request['envelopeId'] === 'envelope_abc');
});

it('keeps contracts away from guests', function () {
    auth()->logout();

    $this->get(route('admin.contracts.index'))->assertRedirect(route('login'));
});
