<?php

/**
 * openapi.json is what the n8n nodes are generated from: it must follow the
 * API. When this fails, export it again against the test database, whose
 * schema comes straight from the migrations (Scramble reads column types):
 *
 *   sail exec -e DB_DATABASE=testing laravel.test php artisan scramble:export --path=openapi.json
 */
it('keeps openapi.json in step with the API', function () {
    $path = storage_path('framework/testing/openapi.json');

    $this->artisan('scramble:export', ['--path' => $path])->assertSuccessful();

    expect(json_decode(file_get_contents($path), true))
        ->toEqual(json_decode(file_get_contents(base_path('openapi.json')), true));
});

it('documents only the token-authenticated API', function () {
    $document = json_decode(file_get_contents(base_path('openapi.json')), true);

    expect($document['components']['securitySchemes'])->toHaveKey('http')
        ->and(array_keys($document['paths']))->toContain('/contracts', '/parties')
        ->not->toContain('/webhooks/documenso', '/parties/{party}/state', '/user')
        ->and($document['paths']['/contracts']['post']['requestBody']['content'])->toHaveKey('multipart/form-data');
});
