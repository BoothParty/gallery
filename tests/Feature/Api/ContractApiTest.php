<?php

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config([
        'services.documenso.api_url' => 'http://documenso.test',
        'services.documenso.token' => 'api_test',
    ]);
});

/**
 * Documenso, for a PDF whose placeholders give the client a signature field
 * (or whichever fields are given).
 *
 * @param  array<int, list<array<string, mixed>>>  $fieldsBySigner
 */
function fakeDocumensoForApi(array $fieldsBySigner = [7 => [['type' => 'SIGNATURE']]]): void
{
    Http::fake([
        'documenso.test/api/v2/envelope/create' => Http::response(['id' => 'envelope_abc']),
        'documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope($fieldsBySigner)),
        'documenso.test/api/v2/envelope/recipient/update-many' => Http::response(['data' => []]),
        'documenso.test/api/v2/envelope/distribute' => Http::response(['recipients' => [['id' => 7, 'token' => 'Q_Sc1-UNzzUgFDXSosf7f']]]),
        'documenso.test/api/v2/envelope/delete' => Http::response(['success' => true]),
    ]);
}

it('keeps contracts away from requests without a token', function (string $method, string $uri) {
    $contract = Contract::factory()->create();

    $this->json($method, str_replace('{contract}', (string) $contract->id, $uri))->assertUnauthorized();
})->with([
    'index' => ['GET', '/api/contracts'],
    'store' => ['POST', '/api/contracts'],
    'show' => ['GET', '/api/contracts/{contract}'],
    'send' => ['POST', '/api/contracts/{contract}/send'],
    'destroy' => ['DELETE', '/api/contracts/{contract}'],
]);

it('lists contracts newest first, without their signing token', function () {
    Sanctum::actingAs(User::factory()->create());
    $sent = Contract::factory()->sent()->create(['created_at' => now()->subDay()]);
    $draft = Contract::factory()->create();

    $this->getJson(route('api.contracts.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $draft->id)
        ->assertJsonPath('data.0.signing_page_url', null)
        ->assertJsonPath('data.1.id', $sent->id)
        ->assertJsonPath('data.1.status', 'sent')
        ->assertJsonPath('data.1.signing_page_url', route('contracts.show', $sent->uuid))
        ->assertJsonMissingPath('data.1.signing_token');
});

it('shows a contract', function () {
    Sanctum::actingAs(User::factory()->create());
    $contract = Contract::factory()->signed()->create();

    $this->getJson(route('api.contracts.show', $contract))
        ->assertOk()
        ->assertJsonPath('data.status', 'signed')
        ->assertJsonPath('data.signed_at', $contract->signed_at->toIso8601String());
});

it('drafts a PDF and answers with what Documenso detected', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    fakeDocumensoForApi();

    $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat-martin.pdf', 120, 'application/pdf'),
    ])
        ->assertCreated()
        ->assertJsonPath('data.title', 'contrat-martin')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('review.signers.0.fields.0.type', 'SIGNATURE')
        ->assertJsonPath('review.issues', []);

    expect(Contract::query()->sole())
        ->status->toBe(ContractStatus::Draft)
        ->user_id->toBe($user->id);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'distribute'));
});

it('sends the contract right away when the client comes with the PDF', function () {
    Sanctum::actingAs(User::factory()->create());
    fakeDocumensoForApi();

    $response = $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])->assertCreated();

    $contract = Contract::query()->sole();

    expect($contract->status)->toBe(ContractStatus::Sent);
    $response->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.signer_email', 'camille@example.com')
        ->assertJsonPath('data.signing_page_url', route('contracts.show', $contract->uuid));
});

it('keeps the draft when the PDF cannot be sent as is', function () {
    Sanctum::actingAs(User::factory()->create());
    fakeDocumensoForApi([7 => [['type' => 'TEXT']]]);

    $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['contract' => 'no signature field'])
        ->assertJsonPath('data.id', Contract::query()->sole()->id)
        ->assertJsonPath('data.status', 'draft');
});

it('asks for both the name and the email of the client', function () {
    Sanctum::actingAs(User::factory()->create());
    Http::fake();

    $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
        'signer_email' => 'camille@example.com',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['signer_name' => "Please provide the client's name along with their email."]);

    Http::assertNothingSent();
});

it('sends a draft to the client', function () {
    Sanctum::actingAs(User::factory()->create());
    fakeDocumensoForApi();
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->postJson(route('api.contracts.send', $contract), [
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.signing_page_url', route('contracts.show', $contract->uuid));
});

it('refuses to send a contract twice', function () {
    Sanctum::actingAs(User::factory()->create());
    Http::fake();
    $contract = Contract::factory()->sent()->create();

    $this->postJson(route('api.contracts.send', $contract), [
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])->assertUnprocessable()->assertJsonValidationErrors(['contract' => 'already been sent']);

    Http::assertNothingSent();
});

it('deletes a contract along with its envelope', function () {
    Sanctum::actingAs(User::factory()->create());
    fakeDocumensoForApi();
    $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);

    $this->deleteJson(route('api.contracts.destroy', $contract))->assertNoContent();

    expect(Contract::query()->count())->toBe(0);
    Http::assertSent(fn (Request $request) => ($request['envelopeId'] ?? null) === 'envelope_abc');
});

it('hands back the draft when Documenso fails while sending it', function () {
    Sanctum::actingAs(User::factory()->create());
    Http::fake([
        'documenso.test/api/v2/envelope/create' => Http::response(['id' => 'envelope_abc']),
        'documenso.test/api/v2/envelope/envelope_abc' => Http::response(documensoEnvelope([7 => [['type' => 'SIGNATURE']]])),
        'documenso.test/api/v2/envelope/recipient/update-many' => Http::response([], 500),
    ]);

    $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
        'signer_name' => 'Camille Martin',
        'signer_email' => 'camille@example.com',
    ])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Documenso turned the request down (HTTP 500).')
        ->assertJsonPath('data.id', Contract::query()->sole()->id)
        ->assertJsonPath('data.status', 'draft');
});

it('gives no signing page link once the client has turned the contract down', function () {
    Sanctum::actingAs(User::factory()->create());
    $contract = Contract::factory()->sent()->create(['status' => ContractStatus::Rejected]);

    $this->getJson(route('api.contracts.show', $contract))
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.signing_page_url', null);
});

it('refuses to delete a signed contract', function () {
    Sanctum::actingAs(User::factory()->create());
    Http::fake();
    $contract = Contract::factory()->signed()->create();

    $this->deleteJson(route('api.contracts.destroy', $contract))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['contract' => 'cannot be deleted']);

    Http::assertNothingSent();
});

it('answers with a readable error when Documenso is not reachable', function () {
    Sanctum::actingAs(User::factory()->create());
    Http::fake(['documenso.test/*' => Http::failedConnection()]);

    $this->postJson(route('api.contracts.store'), [
        'pdf' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf'),
    ])
        ->assertStatus(502)
        ->assertJson(['message' => 'Documenso is not answering. Try again in a moment.']);
});

describe('notion page', function () {
    beforeEach(function () {
        config()->set('services.notion.token', 'secret_test');
        Sanctum::actingAs(User::factory()->create());
    });

    it('creates the contract linked to its notion page', function () {
        fakeDocumensoForApi();
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')
            ->andReturn(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1')));

        $this->postJson(route('api.contracts.store'), [
            'pdf' => UploadedFile::fake()->create('contrat-pinel.pdf', 120, 'application/pdf'),
            'notion_page_id' => 'p1',
        ])
            ->assertCreated()
            ->assertJsonPath('data.notion_page', ['id' => 'p1', 'title' => 'Mariage Pinel', 'url' => 'https://notion.so/p1']);

        expect(Contract::sole()->notionLink->page_id)->toBe('p1');
    });

    it('creates nothing when the notion page cannot be found', function () {
        Http::fake();
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->andThrow(new RuntimeException('gone')));

        $this->postJson(route('api.contracts.store'), [
            'pdf' => UploadedFile::fake()->create('contrat-pinel.pdf', 120, 'application/pdf'),
            'notion_page_id' => 'p1',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['notion_page_id' => 'This Notion page could not be found.']);

        expect(Contract::count())->toBe(0);
        Http::assertNothingSent();
    });

    it('links the notion page given when sending, and keeps its rental', function () {
        fakeDocumensoForApi();
        $rental = ['date' => '2027-06-12', 'offer' => 'Offre premium', 'printing' => false, 'prints' => null, 'options' => []];
        $this->mock(NotionPages::class, function ($mock) use ($rental) {
            $mock->shouldReceive('find')->with('p1')->andReturn(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));
            $mock->shouldReceive('rental')->once()->with('p1')->andReturn($rental);
        });
        $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);
        $contract->linkNotionPage(new NotionPage('p0', 'Mariage Durand', 'https://notion.so/p0'));

        $this->postJson(route('api.contracts.send', $contract), [
            'signer_name' => 'Camille Martin',
            'signer_email' => 'camille@example.com',
            'notion_page_id' => 'p1',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.notion_page.id', 'p1');

        expect($contract->fresh()->rental)->toEqual($rental);
    });

    it('keeps the notion page when sending without one', function () {
        fakeDocumensoForApi();
        $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('rental')->with('p1')
            ->andReturn(['date' => null, 'offer' => null, 'printing' => false, 'prints' => null, 'options' => []]));
        $contract = Contract::factory()->create(['documenso_envelope_id' => 'envelope_abc']);
        $contract->linkNotionPage(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));

        $this->postJson(route('api.contracts.send', $contract), [
            'signer_name' => 'Camille Martin',
            'signer_email' => 'camille@example.com',
        ])->assertOk()->assertJsonPath('data.notion_page.id', 'p1');
    });

    it('shows the notion page of a contract, or null', function () {
        $linked = Contract::factory()->create(['created_at' => now()->subDay()]);
        $linked->linkNotionPage(new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1'));
        Contract::factory()->create();

        $this->getJson(route('api.contracts.index'))
            ->assertJsonPath('data.0.notion_page', null)
            ->assertJsonPath('data.1.notion_page.title', 'Mariage Pinel');
    });
});
