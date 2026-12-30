<?php

use App\Enums\FrameOptionKind;
use App\Models\FrameOption;
use App\Models\Party;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\BrowserPage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

/*
| `LazilyRefreshDatabase` rather than `RefreshDatabase`: the transaction is
| only opened by a test that actually touches the database, so the handful of
| pure unit-style tests in `Feature` stay database-free without having to opt
| out by hand.
*/
pest()->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->in('Feature', 'Web');

/*
|--------------------------------------------------------------------------
| Browser Tests
|--------------------------------------------------------------------------
|
| The browser plugin waits 5 seconds for an element by default, which is not
| enough on the shared CI runners, where three browsers render the same pages
| at once. The generous budget only costs time when a test is about to fail
| anyway.
|
*/

pest()->browser()->timeout(30_000);

/*
| With `--parallel`, the plugin reads `--browser` in the parent process and
| does not hand it over to the workers, which all fall back to Chrome. The
| environment is inherited by the workers, so the CI picks the browser there.
*/
match (getenv('WEB_TESTS_BROWSER')) {
    false, '', 'chrome' => pest()->browser()->inChrome(),
    'firefox' => pest()->browser()->inFirefox(),
    'safari' => pest()->browser()->inSafari(),
};

/**
 * Wraps a visited page so that its clicks are sent once, see Tests\BrowserPage.
 *
 * The visit is passed as a closure because the browser plugin decides which
 * tests need a browser by looking for a "visit(" call in the test's own source.
 */
function browserPage(Closure $visit): BrowserPage
{
    return new BrowserPage($visit());
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * The id of the frame option with this label, such as one of the defaults
 * the migration creates. Labels are unique only within a kind: pass the kind
 * when the same label could exist in two lists.
 */
function frameOptionId(string $label, ?FrameOptionKind $kind = null): int
{
    return FrameOption::query()
        ->where('label', $label)
        ->when($kind, fn ($query) => $query->where('kind', $kind))
        ->sole()->id;
}

/**
 * @return array<string, array<int, bool>>
 */
function hostSession(Party $party): array
{
    return ['party_host' => [$party->id => true]];
}

/**
 * A draft envelope as Documenso's API returns it, trimmed to what the app
 * reads. Each signer is the placeholder recipient Documenso creates from an
 * `rN` placeholder, holding the fields given for it.
 *
 * @param  array<int, list<array<string, mixed>>>  $fieldsBySigner  signer id => fields
 * @return array<string, mixed>
 */
function documensoEnvelope(array $fieldsBySigner): array
{
    $position = 1;

    return [
        'id' => 'envelope_abc',
        'status' => 'DRAFT',
        'team' => ['id' => 3, 'url' => 'boothparty'],
        'recipients' => collect(array_keys($fieldsBySigner))->values()->map(fn (int $id, int $index) => [
            'id' => $id,
            'name' => 'Recipient '.($index + 1),
            'email' => 'recipient.'.($index + 1).'@documenso.com',
        ])->all(),
        'fields' => collect($fieldsBySigner)->flatMap(fn (array $fields, int $id) => array_map(fn (array $field) => [
            'recipientId' => $id,
            'page' => 1,
            'positionX' => 20,
            'positionY' => $position++ * 3,
            'fieldMeta' => [],
            ...$field,
        ], $fields))->values()->all(),
    ];
}

/**
 * The keys that sign the agents' tokens: a fresh checkout has none in storage/.
 */
pest()->beforeEach(function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privateKey);

    config([
        'passport.private_key' => $privateKey,
        'passport.public_key' => openssl_pkey_get_details($key)['key'],
    ]);
})->in('Feature/Mcp');
