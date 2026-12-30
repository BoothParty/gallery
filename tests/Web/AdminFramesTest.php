<?php

use App\Enums\FrameLayer;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FramePage;
use App\Models\User;
use Database\Seeders\FrameSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake([ComposeFramePreviews::class]);
});

it('lists published frames in the library, with tab counts', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSeeIn('[data-tab-count=library]', '14')
        ->assertSeeIn('[data-tab-count=review]', '3')
        ->assertSeeIn('[data-tab-count=ignored]', '1')
        ->assertSee('3 new Canva designs to review')
        ->assertCount('[data-frame-card]', 14)
        ->assertSee('Hidden from clients')
        ->assertDontSee('Cadres photobooth')
        ->assertDontSeeIn('[data-frame-card="Bohème champêtre"]', 'New')
        ->assertNoJavaScriptErrors();
});

it('filters by category and by an accent-free search', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=category]')
        ->click('[data-category-filter][data-option-label="Baptism"]')
        ->assertCount('[data-frame-card]', 2)
        ->assertMissing('[data-category-filter=all]')
        ->click('[data-filter=category]')
        ->click('[data-category-filter=all]')
        ->fill('[aria-label="Search frames"]', 'boheme')
        ->assertCount('[data-frame-card]', 1)
        ->assertSee('Bohème champêtre')
        ->fill('[aria-label="Search frames"]', 'zzz')
        ->assertSee('No frame matches these filters.')
        ->assertNoJavaScriptErrors();
});

it('shows a frame without pages and an empty review queue without errors', function () {
    Frame::factory()->published()->create(['name' => 'Sans page']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSee('Sans page')
        ->assertDontSee('new Canva design')
        ->assertNoJavaScriptErrors();
});

it('publishes a design from the review tab into the library', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertCount('[data-review-row]', 3)
        ->assertSee('No category: pick one before publishing.')
        ->assertDontSee('Detected')
        ->click('[data-review-row="Eucalyptus"] >> text=Publish')
        ->assertSee('“Eucalyptus” added to the library')
        ->assertSeeIn('[data-tab-count=library]', '15')
        ->assertSeeIn('[data-tab-count=review]', '2')
        ->assertNoJavaScriptErrors();
});

it('keeps Publish disabled for a design without category, and ignores then restores it', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertPresent('[data-review-row="Design sans titre"] button[data-publish]:disabled')
        ->click('[data-review-row="Design sans titre"] >> text="Ignore"')
        ->assertSeeIn('[data-tab-count=ignored]', '2')
        ->click('[data-tab-count=ignored]')
        ->click('[data-ignored-row="Design sans titre"] >> text=Back to review')
        ->assertSeeIn('[data-tab-count=review]', '3')
        ->assertNoJavaScriptErrors();
});

it('starts with one drop zone that makes a page the background of both variants', function () {
    $frame = Frame::factory()->withCategories()->create(['name' => 'Amblot']);
    collect(range(0, 3))->each(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Amblot"] >> text=Review')
        ->assertSee('Drag the background page here')
        ->drag('[data-page-tile="1"]', '[data-drop="background:both"]')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 2')
        ->assertSeeIn('[data-cell="background:both"]', 'Background ×1 + ×4')
        ->assertSeeIn('[data-cell="overlay:both"]', 'Optional')
        ->assertSeeIn('[data-page-tile="1"]', 'BG ×1 ×4')
        ->assertDontSee('Drag the background page here')
        ->assertNoJavaScriptErrors();
});

it('splits a shared cell when a page goes to one variant, and merges it back', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Design sans titre"] >> text=Review')
        ->assertSee('New Canva design · to review')
        ->assertSeeIn('[data-cell="background:x1"]', 'Page 1')
        ->assertSeeIn('[data-cell="background:x4"]', 'Page 3')
        ->drag('[data-page-tile="0"]', '[data-layer-row="background"] [data-cell="background:x4"]')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 1')
        ->click('[data-page-tile="1"]')
        ->assertMissing('[data-cell="background:both"]')
        ->assertVisible('[data-drop="background:x1"]')
        ->click('[data-drop="overlay:both"]')
        ->assertVisible('[data-cell="background:both"]')
        ->assertSeeIn('[data-cell="overlay:both"]', 'Page 2')
        ->click('[data-page-tile="2"]')
        ->click('[data-drop="overlay:x4"]')
        ->assertSeeIn('[data-cell="overlay:x1"]', 'Page 2')
        ->assertSeeIn('[data-cell="overlay:x4"]', 'Page 3')
        ->click('[data-page-tile="0"]')
        ->click('[data-drop="overlay:x1"]')
        ->assertSeeIn('[data-cell="background:both"]', 'Required')
        ->assertSeeIn('[data-result="x1"]', 'No ×1 background')
        ->click('[data-page-tile="0"]')
        ->click('[data-drop="background:both"]')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 1')
        ->assertSeeIn('[data-cell="overlay:x1"]', 'Optional')
        ->click('[role=dialog] [data-category-toggle][data-option-label="Wedding"]')
        ->click('[role=dialog] [data-color-option][data-option-label="Sage green"]')
        ->click('[role=dialog] [data-theme-option][data-option-label="Boho & nature"]')
        ->click('Publish to library')
        ->assertSeeIn('[data-tab-count=library]', '15')
        ->assertNoJavaScriptErrors();
});

it('loads the pages the library leaves out when a frame opens, and saves one of them', function () {
    $frame = Frame::factory()->published()->withCategories()->create(['name' => 'Longue']);
    $pages = collect(range(0, 5))->map(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $pages[3]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Edit the frame Longue"]')
        ->assertCount('[data-page-tile]', 6)
        ->assertSeeIn('[data-page-tile="3"]', 'BG ×1')
        ->click('[data-page-tile="5"]')
        ->click('[data-drop="overlay:x1"]')
        ->assertSeeIn('[data-cell="overlay:x1"]', 'Page 6')
        ->assertPresent('[data-saving=false]')
        ->assertCount('[data-page-tile]', 6)
        ->assertNoJavaScriptErrors();

    expect($frame->refresh()->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBe($pages[5]->id);
});

it('says so when the pages of a frame cannot load', function () {
    $frame = Frame::factory()->published()->create(['name' => 'Longue']);
    $pages = collect(range(0, 2))->map(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $pages[1]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertPresent('[data-frame-card="Longue"]');
    $page->script("() => { window.fetch = () => Promise.reject(new TypeError('Failed to fetch')) }");

    $page->click('[aria-label="Edit the frame Longue"]')
        ->assertSee('The other pages could not load')
        ->assertCount('[data-page-tile]', 1);
});

it('removes a page dragged out of its cell', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Design sans titre"] >> text=Review')
        ->drag('[data-slot="background:x4"]', '[role=dialog] [data-category-toggle][data-option-label="Wedding"]')
        ->assertSeeIn('[data-cell="background:x4"]', 'Required')
        ->assertSeeIn('[data-cell="background:x1"]', 'Page 1')
        ->assertNoJavaScriptErrors();
});

it('drags pages with the keyboard, and puts one back with Escape without closing the sheet', function () {
    $frame = Frame::factory()->withCategories()->create(['name' => 'Amblot']);
    collect(range(0, 2))->each(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    // dnd-kit listens for the keys of a drag from the task after the one picking the page up, which the browser may
    // run after the test's next key: each pick-up waits for the page to settle.
    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Amblot"] >> text=Review')
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSee('Drop page 1 here')
        ->settle()
        ->keys('[data-page-tile="0"]', 'Escape')
        ->assertSee('Drag the background page here')
        ->assertVisible('[role=dialog]')
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSee('Drop page 1 here')
        ->settle()
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 1')
        ->keys('[data-page-tile="2"]', 'Enter')
        ->assertVisible('[data-drop="overlay:x1"]')
        ->settle();

    // Each arrow jumps to a target and may scroll the sheet: sent in one burst, the arrows outrun dnd-kit measuring
    // the targets again, so each one waits for the scroll to end.
    foreach (['ArrowDown', 'ArrowDown', 'ArrowDown', 'ArrowLeft', 'ArrowLeft', 'ArrowLeft'] as $arrow) {
        $page->keys('[data-page-tile="2"]', $arrow)->settle();
    }

    $page->keys('[data-page-tile="2"]', 'Enter')
        ->assertSeeIn('[data-cell="overlay:x1"]', 'Page 3')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 1')
        ->assertNoJavaScriptErrors();
});

it('renames and hides a library frame from its sheet', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Edit the frame Terracotta"]')
        ->assertSee('Library frame')
        ->assertDontSee('Detected')
        ->fill('[role=dialog] input[aria-label="Frame name"]', 'Terre cuite')
        ->click('[aria-label="Visible in the client catalogue"]')
        ->assertSee('Only admins can see it.')
        ->click('[role=dialog] >> text=Done')
        ->assertSeeIn('[data-frame-card="Terre cuite"]', 'Hidden from clients')
        ->assertNoJavaScriptErrors();
});

it('duplicates a frame from its sheet and moves to the copy, the Canva copy waiting for a connection', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Edit the frame Terracotta"]')
        ->click('[role=dialog] button >> text=Duplicate')
        ->assertSee('Connect Canva to copy the design.')
        ->assertPresent('[role=menuitem][data-disabled] >> text=Duplicate with the Canva design')
        ->click('[role=menuitem] >> text=Duplicate the frame')
        ->assertValue('[role=dialog] input[aria-label="Frame name"]', 'Terracotta (copy)')
        ->assertSee('New Canva design · to review')
        ->assertNoJavaScriptErrors();

    $original = Frame::query()->where('name', 'Terracotta')->sole();
    expect(Frame::query()->where('name', 'Terracotta (copy)')->sole()->canva_design_id)->toBe($original->canva_design_id);
});

it('hides selected frames in bulk, only among the cards on screen', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Select Bohème champêtre"]')
        ->click('[aria-label="Select Petit nuage"]')
        ->assertSeeIn('[data-bulk-bar]', '2 frames selected')
        ->click('[data-filter=category]')
        ->click('[data-category-filter][data-option-label="Baptism"]')
        ->click('[data-bulk-bar] >> text=Hide from clients')
        ->assertSee('1 frame hidden from clients')
        ->assertSeeIn('[data-frame-card="Petit nuage"]', 'Hidden from clients')
        ->click('[data-filter=category]')
        ->click('[data-category-filter=all]')
        ->assertDontSeeIn('[data-frame-card="Bohème champêtre"]', 'Hidden from clients')
        ->assertNoJavaScriptErrors();
});

it('keeps a published design in the library after a reload', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Eucalyptus"] >> text=Publish')
        ->assertSee('“Eucalyptus” added to the library');

    $page->navigate(route('admin.frames.index'))
        ->assertSeeIn('[data-tab-count=library]', '15')
        ->assertSeeIn('[data-tab-count=review]', '2')
        ->assertNoJavaScriptErrors();
});

it('keeps the pages placed on a frame after a reload', function () {
    $frame = Frame::factory()->withCategories()->create(['name' => 'Amblot']);
    collect(range(0, 2))->each(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Amblot"] >> text=Review')
        ->drag('[data-page-tile="1"]', '[data-drop="background:both"]')
        ->click('[data-page-tile="2"]')
        ->click('[data-drop="overlay:x4"]')
        ->assertPresent('[data-saving=false]');

    $page->navigate(route('admin.frames.index'))
        ->click('[data-tab-count=review]')
        ->click('[data-review-row="Amblot"] >> text=Review')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 2')
        ->assertSeeIn('[data-cell="overlay:x4"]', 'Page 3')
        ->assertNoJavaScriptErrors();
});

it('saves a new name on Enter, and keeps the saved one when the field is emptied', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Edit the frame Terracotta"]')
        ->fill('[role=dialog] input[aria-label="Frame name"]', '  Terre cuite ')
        ->keys('[role=dialog] input[aria-label="Frame name"]', 'Enter')
        ->assertPresent('[data-saving=false]')
        ->fill('[role=dialog] input[aria-label="Frame name"]', '   ')
        ->click('[role=dialog] [data-category-toggle][data-option-label="Wedding"]')
        ->assertValue('[role=dialog] input[aria-label="Frame name"]', 'Terre cuite')
        ->assertPresent('[data-saving=false]');

    $page->navigate(route('admin.frames.index'))
        ->assertPresent('[data-frame-card="Terre cuite"]')
        ->assertNoJavaScriptErrors();
});

it('keeps frames hidden in bulk after a reload', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Select Petit nuage"]')
        ->click('[data-bulk-bar] >> text=Hide from clients')
        ->assertSee('1 frame hidden from clients');

    $page->navigate(route('admin.frames.index'))
        ->assertSeeIn('[data-frame-card="Petit nuage"]', 'Hidden from clients')
        ->assertNoJavaScriptErrors();
});

it('puts the screen back when the server turns a change down', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('[data-tab-count=review]')->assertPresent('[data-review-row="Eucalyptus"]');

    // Categories alone: a bare detach() would empty the colours and themes too, all three sharing one pivot.
    $categories = Frame::query()->where('name', 'Eucalyptus')->firstOrFail()->categories();
    $categories->detach($categories->pluck('frame_options.id')->all());

    $page->click('[data-review-row="Eucalyptus"] >> text=Publish')
        ->assertSee('needs a category, a colour, a theme and a background page')
        ->assertSeeIn('[data-tab-count=review]', '3')
        ->assertSeeIn('[data-tab-count=library]', '14')
        ->assertNoJavaScriptErrors();
});

it('keeps two categories picked one right after the other', function () {
    $frame = Frame::factory()->withCategories()->create(['name' => 'Rapide']);
    $background = FramePage::factory()->for($frame)->create(['position' => 0]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $background);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertSee('No category: pick one before publishing.')
        ->click('[data-review-row="Rapide"] >> text=Review')
        ->click('[role=dialog] [data-category-toggle][data-option-label="Wedding"]')
        ->click('[role=dialog] [data-category-toggle][data-option-label="Party"]')
        ->assertPresent('[data-saving=false]')
        ->keys('[role=dialog]', 'Escape')
        ->assertSeeIn('[data-review-row="Rapide"]', 'No ×4 background page.');

    expect($frame->refresh()->categories->pluck('label')->all())->toBe(['Wedding', 'Party']);
});

it('says the library is empty rather than blaming filters', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSee('No frame in the library yet.')
        ->assertDontSee('No frame matches these filters.')
        ->assertSeeIn('[data-tab-count=library]', '0')
        ->assertNoJavaScriptErrors();
});

it('gives portrait and landscape cards the same preview height', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertCount('[data-frame-card]', 14);

    $heights = $page->script(<<<'JS'
        () => [...new Set([...document.querySelectorAll('[data-frame-card] > button')].map((button) => Math.round(button.getBoundingClientRect().height)))]
    JS);

    expect($heights)->toHaveCount(1);
});

it('opens a detail sheet wide enough for the page mapping', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('[aria-label="Edit the frame Terracotta"]')->assertSee('Library frame');

    $width = $page->script("() => document.querySelector('[role=dialog]').getBoundingClientRect().width");

    expect((int) $width)->toBe(620);
});

it('sizes the format filter like the search input', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertPresent('[data-orientation-filter=all]');

    $heights = $page->script(<<<'JS'
        () => [
            Math.round(document.querySelector('[aria-label="Search frames"]').getBoundingClientRect().height),
            Math.round(document.querySelector('[data-orientation-filter=all]').parentElement.getBoundingClientRect().height),
        ]
    JS);

    expect($heights[1])->toBe($heights[0]);
});

it('shows only the used pages of a long design in the review tab', function () {
    $frame = Frame::factory()->create(['name' => 'Amblot', 'canva_title' => '12-12-26_Amblot']);
    $pages = collect(range(0, 14))->map(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]));
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $pages[3]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $pages[3]);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $pages[7]);
    $unmapped = Frame::factory()->create(['name' => 'Sans variante', 'canva_title' => '13-12-26_Durand']);
    FramePage::factory()->for($unmapped)->count(3)->sequence(['position' => 0], ['position' => 1], ['position' => 2])->create();

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertCount('[data-review-row="Amblot"] [data-review-page]', 2)
        ->assertSeeIn('[data-review-row="Amblot"]', 'P4 → background ×1 ×4')
        ->assertSeeIn('[data-review-row="Amblot"]', 'P8 → overlay ×4')
        ->assertSeeIn('[data-review-row="Amblot"]', '+13 other pages')
        ->assertCount('[data-review-row="Sans variante"] [data-review-page]', 1)
        ->assertSeeIn('[data-review-row="Sans variante"]', '+2 other pages')
        ->assertNoJavaScriptErrors();
});

it('lines review rows up whatever their orientation and page count', function () {
    $this->seed(FrameSeeder::class);
    $long = Frame::factory()->landscape()->create(['name' => 'Amblot']);
    $longPages = collect(range(0, 13))->map(fn (int $position) => FramePage::factory()->for($long)->create(['position' => $position]));
    $long->assignPage(FrameLayer::Background, FrameVariant::Single, $longPages[12]);
    $long->assignPage(FrameLayer::Background, FrameVariant::Quad, $longPages[12]);
    $layered = Frame::factory()->create(['name' => 'Quatre couches']);
    $layeredPages = collect(range(0, 4))->map(fn (int $position) => FramePage::factory()->for($layered)->create(['position' => $position]));
    $layered->assignPage(FrameLayer::Background, FrameVariant::Single, $layeredPages[0]);
    $layered->assignPage(FrameLayer::Background, FrameVariant::Quad, $layeredPages[1]);
    $layered->assignPage(FrameLayer::Overlay, FrameVariant::Single, $layeredPages[2]);
    $layered->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $layeredPages[3]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('[data-tab-count=review]')->assertCount('[data-review-row]', 5);

    $layout = $page->script(<<<'JS'
        () => ({
            heights: [...new Set([...document.querySelectorAll('[data-review-row]')].map((row) => Math.round(row.getBoundingClientRect().height)))],
            titles: [...new Set([...document.querySelectorAll('[data-review-title]')].map((title) => Math.round(title.getBoundingClientRect().left)))],
            counters: [...new Set([...document.querySelectorAll('[data-review-more]')].map((counter) => Math.round(counter.getBoundingClientRect().left)))],
            overflowingLabels: [...document.querySelectorAll('[data-review-page] > span:last-child')].filter((label) => label.scrollHeight > label.clientHeight).length,
        })
    JS);

    expect($layout['heights'])->toHaveCount(1)
        ->and($layout['titles'])->toHaveCount(1)
        ->and($layout['counters'])->toHaveCount(1)
        ->and($layout['overflowingLabels'])->toBe(0);
});
