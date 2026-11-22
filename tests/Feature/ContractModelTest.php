<?php

use App\Enums\ContractStatus;
use App\Models\Contract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('starts as a draft with a public uuid beside its integer key', function () {
    $contract = Contract::factory()->create();

    expect($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->id)->toBeInt()
        ->and(Str::isUuid($contract->uuid))->toBeTrue();
});

it('keeps the signing token encrypted at rest and out of serialization', function () {
    $contract = Contract::factory()->sent()->create(['signing_token' => 'Q_Sc1-UNzzUgFDXSosf7f']);

    $stored = DB::table('contracts')->where('id', $contract->id)->value('signing_token');

    expect($stored)->not->toBe('Q_Sc1-UNzzUgFDXSosf7f')
        ->and($contract->fresh()->signing_token)->toBe('Q_Sc1-UNzzUgFDXSosf7f')
        ->and($contract->toArray())->not->toHaveKey('signing_token');
});
