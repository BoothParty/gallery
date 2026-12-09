<?php

use App\Models\Party;
use App\Models\Picture;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\PartySources\NotionPartySource;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/*
 * The row is asserted before it is clicked because navigate() hands the page
 * back while the navigation is still in flight, and a click sent during it is
 * interrupted.
 */
function openFirstPartyDetails(object $page): object
{
    return $page->assertVisible('table tbody tr:first-child td:nth-child(2)')
        ->click('table tbody tr:first-child td:nth-child(2)');
}

// ── Page header ───────────────────────────────────────────────────────────────

it('explains the page under the heading', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->assertSeeIn('main > div h1 + p', 'Events with an online gallery.')
        ->assertNoJavaScriptErrors();
});

it('shows every column filter in the toolbar', function () {
    $owner = User::factory()->create();
    Party::factory()->for($owner)->count(2)->create(['expire_at' => null, 'created_at' => '2026-03-05 12:00:00']);
    Party::factory()->expired()->create(['user_id' => null, 'created_at' => '2026-04-10 12:00:00']);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->assertVisible('button.border-dashed:has-text("Owner")')
        ->assertVisible('button.border-dashed:has-text("State")')
        ->assertVisible('button.border-dashed:has-text("Expires")')
        ->assertVisible('button.border-dashed:has-text("Created")')
        ->assertDontSee('Show 1 more')
        ->assertNoJavaScriptErrors();
});

it('shows the state and a tinted expiry date for each party', function () {
    Party::factory()->create(['expire_at' => null, 'created_at' => '2026-03-05 12:00:00']);
    Party::factory()->create(['expire_at' => now()->addMonth()]);
    Party::factory()->create(['expire_at' => now()->addDays(3)]);
    Party::factory()->expired()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->assertSeeIn('table tbody tr:nth-child(1) [data-expiry=none]', 'No expiry')
        ->assertSeeIn('table tbody tr:nth-child(1)', '5 mars 2026')
        ->assertSeeIn('table tbody tr:nth-child(1)', 'Online')
        ->assertPresent('table tbody tr:nth-child(2) [data-expiry=active]')
        ->assertPresent('table tbody tr:nth-child(3) [data-expiry=soon]')
        ->assertPresent('table tbody tr:nth-child(4) [data-expiry=expired]')
        ->assertSeeIn('table tbody tr:nth-child(4)', 'Expired')
        ->assertNoJavaScriptErrors();
});

it('sums up each party under its name, with a link to its pictures', function () {
    $party = Party::factory()->create(['name' => 'camille-antoine', 'display_name' => 'Camille & Antoine']);
    Picture::factory()->for($party)->count(2)->create(['size' => 254_000_000]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->assertSeeIn('table tbody tr:first-child', 'Camille & Antoine')
        ->assertSeeIn('table tbody tr:first-child', 'camille-antoine · 2 photos · 508 MB')
        ->assertAttribute('table tbody tr:first-child a', 'href', route('party.dashboard.pictures', $party))
        ->assertNoJavaScriptErrors();
});

// ── Create dialog ─────────────────────────────────────────────────────────────

it('offers the expiry durations in the create dialog', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create party')
        ->assertSee('Available for')
        ->assertAttribute('button[aria-pressed="true"]', 'aria-pressed', 'true')
        ->assertSeeIn('button[aria-pressed="true"]', 'No expiry')
        ->assertSee('The link stays available with no time limit.')
        ->assertSee('Custom date')
        ->assertNoJavaScriptErrors();
});

it('creates a party expiring on a custom date picked in the calendar', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create party')
        ->fill('#create-party-name', 'Custom Party')
        ->click('Custom date')
        ->click('button[aria-label="Go to the Next Month"]')
        ->click('[data-slot=popover-content] td:not([data-outside]) button >> text="15"')
        ->assertSee('The link will expire on')
        ->click('Save party')
        // The dialog closes once the party is saved: only then is it worth reading back.
        ->assertMissing('#create-party-name')
        ->assertNoJavaScriptErrors();

    $day = now()->addMonthNoOverflow()->day(15);
    $expireAt = Party::query()->where('name', 'Custom Party')->sole()->expire_at;

    // The end of the chosen day in the browser's timezone, which may spill over in UTC.
    expect($expireAt->between($day->copy()->startOfDay(), $day->copy()->addDay()->endOfDay()))->toBeTrue();
});

it('creates a party expiring after the chosen duration', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create party')
        ->fill('#create-party-name', 'Browser Party')
        ->click('30 days')
        ->click('Save party')
        ->assertMissing('#create-party-name')
        ->assertNoJavaScriptErrors();

    $expireAt = Party::query()->where('name', 'Browser Party')->sole()->expire_at;

    expect($expireAt->between(now()->addDays(29), now()->addDays(31)))->toBeTrue();

    openFirstPartyDetails($page->navigate(route('admin.parties.index')))
        ->assertSee('The link will expire on')
        ->assertNoJavaScriptErrors();
});

// ── Bulk create dialog ────────────────────────────────────────────────────────

it('prefills party names from the upcoming events in the bulk create dialog', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertSee('Create parties from upcoming events')
        ->assertVisible('#bulk-create-party-name-0')
        ->assertSee('.'.config('party.domain'))
        ->assertNoJavaScriptErrors();

    expect($page->value('#bulk-create-party-name-0'))->toMatch('/^[a-z0-9-]+$/');
});

it('prefills the party name from the gallery name of the source event', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertVisible('#bulk-create-party-name-0')
        ->assertNoJavaScriptErrors();

    expect($page->value('#bulk-create-party-name-0'))->toBe('domaine-des-tilleuls-2026');
});

it('creates the selected parties from the bulk create dialog', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertVisible('#bulk-create-party-name-0')
        ->click('#bulk-create-select-0')
        ->fill('#bulk-create-party-name-0', 'browser-bulk-party')
        ->click('Create 1 party')
        ->assertNoJavaScriptErrors();

    expect(Party::query()->where('name', 'browser-bulk-party')->exists())->toBeTrue();
});

it('offers the posters of the created parties once the bulk creation succeeds', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertVisible('#bulk-create-party-name-0')
        ->click('#bulk-create-select-0')
        ->fill('#bulk-create-party-name-0', 'browser-poster-party')
        ->click('Create 1 party')
        ->assertSee('1 party created')
        ->assertSee('Download poster')
        ->assertVisible('#bulk-create-download-posters')
        ->assertNoJavaScriptErrors();

    expect($page->attribute('#bulk-create-download-posters', 'href'))
        ->toEndWith('/admin/parties/browser-poster-party/poster');
});

it('bundles the posters in a zip when several parties are created', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertVisible('#bulk-create-party-name-0')
        ->click('#bulk-create-select-0')
        ->click('#bulk-create-select-1')
        ->click('Create 2 parties')
        ->assertSee('Download all 2 posters (.zip)')
        ->assertNoJavaScriptErrors();

    expect($page->attribute('#bulk-create-download-posters', 'href'))
        ->toContain('/admin/parties/posters?parties[0]=');
});

it('reloads the upcoming events from the bulk create dialog', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertVisible('#bulk-create-party-name-0')
        ->click('#bulk-create-refresh')
        ->assertVisible('#bulk-create-party-name-0')
        ->assertNoJavaScriptErrors();
});

it('marks the events already turned into a party', function () {
    config()->set('party.sources', ['notion' => NotionPartySource::class]);
    Cache::put('party-sources.upcoming-events', [[
        'id' => 'notion:page-1',
        'name' => 'Mariage Domaine des Tilleuls',
        'starts_at' => null,
        'gallery_name' => null,
        'url' => null,
        'source_key' => 'notion',
        'source_label' => 'Notion',
    ]], now()->addMinutes(10));
    Party::factory()
        ->create(['name' => 'mariage-domaine-des-tilleuls'])
        ->linkNotionPage(new NotionPage('page-1', 'Mariage Domaine des Tilleuls', 'https://www.notion.so/page1'));

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click('Create from events')
        ->assertSee('Already created')
        ->assertNoJavaScriptErrors();

    expect($page->attribute('#bulk-create-party-name-0', 'disabled'))->not->toBeNull();
    expect($page->value('#bulk-create-party-name-0'))->toBe('mariage-domaine-des-tilleuls');
});

// ── Edit dialog ───────────────────────────────────────────────────────────────

it('preselects the current expiry in the edit dialog', function () {
    Party::factory()->create([
        'name' => 'Timed Party',
        'expire_at' => '2030-06-15 18:00:00',
    ]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertSeeIn('button[aria-pressed="true"]', '2030')
        ->assertSee('The link will expire on')
        ->assertSee('90 days')
        ->assertNoJavaScriptErrors();
});

it('says when the current expiry is already past', function () {
    Party::factory()->expired()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertSee('The link expired on')
        ->assertNoJavaScriptErrors();
});

it('leaves the expiry date untouched when the dialog is saved unchanged', function () {
    $party = Party::factory()->create([
        'name' => 'Stable Party',
        'expire_at' => '2030-06-15 18:00:00',
    ]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->click('Update party')
        ->assertNoJavaScriptErrors();

    expect($party->refresh()->expire_at?->toDateTimeString())->toBe('2030-06-15 18:00:00');
});

it('removes the expiry from the edit dialog', function () {
    $party = Party::factory()->create([
        'name' => 'Clearable Party',
        'expire_at' => '2030-06-15 18:00:00',
    ]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->click('No expiry')
        ->click('Update party')
        ->assertNoJavaScriptErrors();

    expect($party->refresh()->expire_at)->toBeNull();
});

it('sets a duration from the edit dialog', function () {
    $party = Party::factory()->create(['expire_at' => null]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertSeeIn('button[aria-pressed="true"]', 'No expiry')
        ->click('90 days')
        ->click('Update party')
        ->assertNoJavaScriptErrors();

    expect($party->refresh()->expire_at->between(now()->addDays(89), now()->addDays(91)))->toBeTrue();
});

// ── Poster ────────────────────────────────────────────────────────────────────

it('links to the poster download from the details dialog', function () {
    $party = Party::factory()->create(['name' => 'poster-party']);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertVisible('#download-party-poster')
        ->assertAttributeContains('#download-party-poster', 'href', route('admin.parties.poster', $party, absolute: false))
        ->assertNoJavaScriptErrors();
});

// ── Event metadata ────────────────────────────────────────────────────────────

it('saves the display name and description from the edit dialog', function () {
    $party = Party::factory()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->fill('#edit-party-display-name', 'Camille & Antoine')
        ->fill('#edit-party-description', 'Samedi 12 septembre · Domaine des Ormes')
        ->click('Update party')
        ->assertNoJavaScriptErrors();

    expect($party->refresh())
        ->display_name->toBe('Camille & Antoine')
        ->description->toBe('Samedi 12 septembre · Domaine des Ormes');
});

it('prefills the metadata in the edit dialog', function () {
    Party::factory()->create([
        'display_name' => 'Stored Title',
        'description' => 'Stored description',
    ]);

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertValue('#edit-party-display-name', 'Stored Title')
        ->assertValue('#edit-party-description', 'Stored description')
        ->assertNoJavaScriptErrors();
});

it('offers a banner file field in the edit dialog', function () {
    Party::factory()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertVisible('#edit-party-banner')
        ->assertAttribute('#edit-party-banner', 'type', 'file')
        ->assertNoJavaScriptErrors();
});

it('previews the current banner and offers to remove it', function () {
    $party = Party::factory()->withBanner()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertVisible('#edit-party-banner-preview')
        ->assertAttribute('#edit-party-banner-preview', 'src', $party->bannerUrl())
        ->assertVisible('#edit-party-remove-banner')
        ->assertNoJavaScriptErrors();
});

it('hides the banner preview and removal box when the party has no banner', function () {
    Party::factory()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->assertMissing('#edit-party-banner-preview')
        ->assertMissing('#edit-party-remove-banner')
        ->assertNoJavaScriptErrors();
});

it('removes the banner from the edit dialog', function () {
    $party = Party::factory()->withBanner()->create();

    $page = browserPage(fn () => visit(route('admin.parties.index')));

    openFirstPartyDetails($page)
        ->click('#edit-party-remove-banner')
        ->click('Update party')
        ->assertNoJavaScriptErrors();

    expect($party->refresh()->banner_path)->toBeNull();
});

// ── Authentication ────────────────────────────────────────────────────────────

it('signs the user out from the sidebar menu', function () {
    $page = browserPage(fn () => visit(route('admin.parties.index')));

    $page->click(auth()->user()->name)
        ->click('Log out')
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});
