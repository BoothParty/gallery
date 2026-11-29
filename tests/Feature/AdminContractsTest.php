<?php

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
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
            ->where('rows.0.signing_page_url', null)
            ->where('rows.1.id', $older->id)
            ->where('rows.1.status', 'signed')
            ->where('rows.1.signer_email', $older->signer_email)
            ->where('rows.1.signing_page_url', route('contracts.show', $older->uuid))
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
        ->assertJson(['message' => 'Documenso turned the request down (HTTP 500).']);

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

it('keeps a signed contract and its envelope', function () {
    Http::fake();
    $contract = Contract::factory()->signed()->create();

    $this->from(route('admin.contracts.index'))
        ->delete(route('admin.contracts.destroy', $contract))
        ->assertSessionHasErrors('contract');

    expect($contract->fresh())->not->toBeNull();
    Http::assertNothingSent();
});

it('reviews a draft as Documenso holds it', function () {
    Http::fake(['documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]]))]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->getJson(route('admin.contracts.review', $contract))
        ->assertOk()
        ->assertJsonPath('signers.0.fields.0.type', 'SIGNATURE')
        ->assertJsonPath('issues', []);
});

it('answers with a readable error when Documenso is not reachable', function () {
    Http::fake(['documenso.test/*' => Http::failedConnection()]);
    $contract = Contract::factory()->create();

    $this->getJson(route('admin.contracts.review', $contract))
        ->assertStatus(502)
        ->assertJson(['message' => 'Documenso is not answering. Try again in a moment.']);
});

it('sends a draft to the client', function () {
    Http::fake([
        'documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]])),
        'documenso.test/api/v2/envelope/recipient/update-many' => Http::response(['data' => []]),
        'documenso.test/api/v2/envelope/distribute' => Http::response(['recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f']]]),
    ]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->postJson(route('admin.contracts.send', $contract), [
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])->assertOk()->assertJson(['status' => 'sent']);

    expect($contract->fresh())
        ->status->toBe(ContractStatus::Sent)
        ->signer_email->toBe('camille@example.com');
});

it('asks for the client before calling Documenso', function () {
    Http::fake();
    $contract = Contract::factory()->create();

    $this->postJson(route('admin.contracts.send', $contract), ['signer_email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'signer_name' => "Please provide the client's name.",
            'signer_email' => 'The email address is not valid.',
        ]);

    Http::assertNothingSent();
});

it('refuses to send a draft the client cannot sign', function () {
    Http::fake(['documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']], 8 => []]))]);
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->postJson(route('admin.contracts.send', $contract), [
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])->assertUnprocessable()->assertJsonValidationErrors(['contract' => 'plans 2 signers']);

    expect($contract->fresh()->status)->toBe(ContractStatus::Draft);
});

describe('rental recap', function () {
    beforeEach(function () {
        config()->set('services.notion.token', 'secret_test');
        Http::fake([
            'documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]])),
            'documenso.test/api/v2/envelope/recipient/update-many' => Http::response(['data' => []]),
            'documenso.test/api/v2/envelope/distribute' => Http::response(['recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f']]]),
        ]);
        $this->contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);
        $this->rental = ['date' => '2027-06-12', 'offer' => 'Offre premium', 'printing' => true, 'prints' => 300, 'options' => ['Galerie en ligne']];
    });

    it('keeps on the contract the rental of its notion page as it was when sent', function () {
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('rental')->once()->with('p1')->andReturn($this->rental));
        $this->contract->linkNotionPage(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));

        $this->postJson(route('admin.contracts.send', $this->contract), ['signer_name' => 'Camille Martin', 'signer_email' => 'camille@example.com'])
            ->assertOk();

        expect($this->contract->fresh())
            ->status->toBe(ContractStatus::Sent)
            ->rental->toEqual($this->rental);
    });

    it('sends a contract without notion page with no rental recap', function () {
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldNotReceive('rental'));

        $this->postJson(route('admin.contracts.send', $this->contract), ['signer_name' => 'Camille Martin', 'signer_email' => 'camille@example.com'])
            ->assertOk();

        expect($this->contract->fresh())->status->toBe(ContractStatus::Sent)->rental->toBeNull();
    });

    it('sends nothing while the notion page cannot be read', function () {
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('rental')->andThrow(new RuntimeException('down')));
        $this->contract->linkNotionPage(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));

        $this->postJson(route('admin.contracts.send', $this->contract), ['signer_name' => 'Camille Martin', 'signer_email' => 'camille@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract' => 'The rental could not be read from Notion, try again in a moment.']);

        expect($this->contract->fresh())->status->toBe(ContractStatus::Draft);
        Http::assertNothingSent();
    });
});

it('keeps contracts away from guests', function () {
    auth()->logout();

    $this->get(route('admin.contracts.index'))->assertRedirect(route('login'));
});
