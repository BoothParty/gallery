<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FrameOption;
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
    // run after the test's next key: each pick-up gets a short pause.
    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Amblot"] >> text=Review')
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSee('Drop page 1 here')
        ->wait(0.2)
        ->keys('[data-page-tile="0"]', 'Escape')
        ->assertSee('Drag the background page here')
        ->assertVisible('[role=dialog]')
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSee('Drop page 1 here')
        ->wait(0.2)
        ->keys('[data-page-tile="0"]', 'Enter')
        ->assertSeeIn('[data-cell="background:both"]', 'Page 1')
        ->keys('[data-page-tile="2"]', 'Enter')
        ->assertVisible('[data-drop="overlay:x1"]')
        ->wait(0.2);

    // Each arrow jumps to a target and may scroll the sheet: sent in one burst, the arrows outrun dnd-kit measuring
    // the targets again, so each one gets the same short pause.
    foreach (['ArrowDown', 'ArrowDown', 'ArrowDown', 'ArrowLeft', 'ArrowLeft', 'ArrowLeft'] as $arrow) {
        $page->keys('[data-page-tile="2"]', $arrow)->wait(0.2);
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

it('offers to connect Canva, then to sync once connected', function () {
    config(['services.canva.client_id' => 'OC-test']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertSee('Connect Canva')
        ->assertAttribute('a[data-canva-connect]', 'href', route('admin.canva.connect'))
        ->assertMissing('[aria-label="Canva sync options"]')
        ->assertNoJavaScriptErrors();

    CanvaConnection::factory()->create();

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertDontSee('Connect Canva')
        ->assertPresent('[aria-label="Canva sync options"]')
        ->assertNoJavaScriptErrors();
});

it('gives the sync button and its menu the same height', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertPresent('[aria-label="Canva sync options"]');

    $heights = $page->script(<<<'JS'
        () => [
            Math.round(document.querySelector('button[data-syncing]').getBoundingClientRect().height),
            Math.round(document.querySelector('[aria-label="Canva sync options"]').getBoundingClientRect().height),
        ]
    JS);

    expect($heights[1])->toBe($heights[0]);
});

it('shows no Canva button when Canva is not configured', function () {
    config(['services.canva.client_id' => null]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->assertDontSee('Connect Canva')
        ->assertMissing('[aria-label="Canva sync options"]')
        ->assertNoJavaScriptErrors();
});

it('disconnects Canva from the sync menu', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('[aria-label="Canva sync options"]')
        ->click('Disconnect Canva')
        ->assertSee('Connect Canva')
        ->assertNoJavaScriptErrors();

    expect(CanvaConnection::count())->toBe(0);
});

it('starts a sync and shows it running', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Queue::fake();

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('button[data-syncing]')
        ->assertSee('Sync started')
        ->assertPresent('button[data-syncing="true"]:disabled')
        ->assertNoJavaScriptErrors();
    Queue::assertPushed(SyncCanvaFrames::class);
});

it('shows the thumbnail of a page once it is downloaded', function () {
    $frame = Frame::factory()->published()->create(['name' => 'Avec image']);
    FramePage::factory()->for($frame)->downloaded("frames/{$frame->uuid}/0")->create(['position' => 0]);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertAttributeContains('[data-frame-card="Avec image"] img', 'src', '0-thumb.webp');
});

it('lays the transparent version of an overlay page over the background', function () {
    $frame = Frame::factory()->create(['name' => 'Calque']);
    $background = FramePage::factory()->for($frame)->downloaded('frames/x/0')->create(['position' => 0]);
    $overlay = FramePage::factory()->for($frame)->downloaded('frames/x/1')->create(['position' => 1]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $background);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $background);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $overlay);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $overlay);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Calque"] >> text=Review')
        ->assertAttributeContains('[data-cell="overlay:both"] img', 'src', '1-transparent-thumb.webp')
        ->assertAttributeContains('[data-cell="background:both"] img', 'src', '0-thumb.webp')
        ->assertAttributeDoesntContain('[data-cell="background:both"] img', 'src', 'transparent')
        ->assertAttributeContains('[data-result="x1"] img >> nth=0', 'src', '0-thumb.webp')
        ->assertAttributeContains('[data-result="x1"] img >> nth=2', 'src', '1-transparent-thumb.webp')
        ->assertAttributeContains('[data-page-tile="1"] img', 'src', '1-thumb.webp')
        ->assertAttributeDoesntContain('[data-page-tile="1"] img', 'src', 'transparent');
});

it('lays the sample photos of the frame orientation between the background and the overlay', function () {
    $frame = Frame::factory()->create(['name' => 'Photos', 'orientation' => FrameOrientation::Landscape]);
    $background = FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/x/0.png']);
    $overlay = FramePage::factory()->for($frame)->create(['position' => 1, 'image_path' => 'frames/x/1.png', 'transparent_image_path' => 'frames/x/1-transparent.png']);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $background);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $background);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $overlay);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->click('[data-review-row="Photos"] >> text=Review')
        ->assertAttributeContains('[data-result="x1"] img >> nth=0', 'src', '0.png')
        ->assertAttributeContains('[data-result="x1"] img >> nth=1', 'src', 'sample-landscape-x1.webp')
        ->assertAttributeContains('[data-result="x4"] img >> nth=1', 'src', 'sample-landscape-x4.webp')
        ->assertAttributeContains('[data-result="x4"] img >> nth=2', 'src', '1-transparent.png')
        ->assertNoJavaScriptErrors();
});

it('shows frames imported while the page was open', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Queue::fake();

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('button[data-syncing]')->assertSee('Sync started');

    Frame::factory()->create(['canva_title' => 'Arrivé par la synchro']);

    $page->click('[data-tab-count=review]')
        ->assertSee('Arrivé par la synchro')
        ->assertNoJavaScriptErrors();
});

it('keeps polling until a just imported frame gets its pages', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create(['last_synced_at' => now()]);
    $frame = Frame::factory()->create(['canva_title' => 'Tout juste importé']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));
    $page->click('[data-tab-count=review]')->assertSee('Tout juste importé');

    FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => "frames/{$frame->uuid}/0-1.png"]);

    $page->assertPresent('[data-review-row="'.$frame->name.'"] img');
});

it('picks several colours and themes in the sheet, and takes one back', function () {
    $frame = Frame::factory()->unclassified()->withCategories('Party')->withPages()->create(['name' => 'Neuf']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertSeeIn('[data-review-row="Neuf"]', 'No colour: pick one before publishing.')
        ->click('[data-review-row="Neuf"] >> text=Review')
        ->assertSeeIn('[role=dialog] [data-color-option][data-option-label="Sage green"]', 'Sage green')
        ->click('[role=dialog] [data-color-option][data-option-label="Sage green"]')
        ->click('[role=dialog] [data-color-option][data-option-label="Neon"]')
        ->assertAttribute('[role=dialog] [data-color-option][data-option-label="Neon"]', 'aria-pressed', 'true')
        ->assertAttribute('[role=dialog] [data-color-option][data-option-label="Sage green"]', 'aria-pressed', 'true')
        ->click('[role=dialog] [data-color-option][data-option-label="Sage green"]')
        ->assertAttribute('[role=dialog] [data-color-option][data-option-label="Sage green"]', 'aria-pressed', 'false')
        ->click('[role=dialog] [data-theme-option][data-option-label="Festive & colourful"]')
        ->click('[role=dialog] [data-theme-option][data-option-label="Boho & nature"]')
        ->assertAttribute('[role=dialog] [data-theme-option][data-option-label="Festive & colourful"]', 'aria-pressed', 'true')
        ->assertPresent('[data-saving=false]');

    $frame->refresh();

    expect($frame->colors->pluck('label')->all())->toBe(['Neon'])
        ->and($frame->themes->pluck('label')->all())->toBe(['Boho & nature', 'Festive & colourful']);
});

it('warns about a missing theme on a review row', function () {
    Frame::factory()->withPages()->withCategories('Party')->withColors('Dusty pink')->withThemes()->create(['name' => 'Sans ambiance']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-tab-count=review]')
        ->assertSeeIn('[data-review-row="Sans ambiance"]', 'No theme: pick one before publishing.')
        ->assertNoJavaScriptErrors();
});

it('finds a frame by its colour or theme in the search', function () {
    Frame::factory()->published()->withColors('Sage green')->withThemes('Festive & colourful')->create(['name' => 'Un']);
    Frame::factory()->published()->withColors('Dusty pink')->withThemes('Boho & nature')->create(['name' => 'Deux']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->fill('[aria-label="Search frames"]', 'sage')
        ->assertCount('[data-frame-card]', 1)
        ->assertPresent('[data-frame-card="Un"]')
        ->fill('[aria-label="Search frames"]', 'boho')
        ->assertCount('[data-frame-card]', 1)
        ->assertPresent('[data-frame-card="Deux"]')
        ->assertNoJavaScriptErrors();
});

it('filters the library by colour and theme', function () {
    Frame::factory()->published()->withCategories('Wedding')->withColors('Sage green')->withThemes('Boho & nature')->create(['name' => 'Un']);
    Frame::factory()->published()->withCategories('Wedding')->withColors('Sage green')->withThemes('Festive & colourful')->create(['name' => 'Deux']);
    Frame::factory()->published()->withCategories('Party')->withColors('Dusty pink')->withThemes('Boho & nature')->create(['name' => 'Trois']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=color]')
        ->assertSeeIn('[data-color-filter][data-option-label="Dusty pink"]', 'Dusty pink')
        ->click('[data-color-filter][data-option-label="Sage green"]')
        ->assertCount('[data-frame-card]', 2)
        ->click('[data-filter=theme]')
        ->click('[data-theme-filter][data-option-label="Festive & colourful"]')
        ->assertCount('[data-frame-card]', 1)
        ->assertSee('Deux')
        ->click('[data-filter=category]')
        ->click('[data-category-filter][data-option-label="Party"]')
        ->assertCount('[data-frame-card]', 0)
        ->assertSee('No frame matches these filters.')
        ->assertNoJavaScriptErrors();
});

it('shows the picked value on the closed menu', function () {
    Frame::factory()->published()->withColors('Sage green')->create(['name' => 'Un']);
    Frame::factory()->published()->withColors('Dusty pink')->create(['name' => 'Deux']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertSeeIn('[data-filter=color]', 'Colour')
        ->click('[data-filter=color]')
        ->click('[data-color-filter][data-option-label="Sage green"]')
        ->assertSeeIn('[data-filter=color]', 'Sage green')
        ->assertCount('[data-frame-card]', 1)
        ->assertMissing('[data-color-filter=all]')
        ->click('[data-filter=color]')
        ->assertAttributeContains('[data-color-filter][data-option-label="Sage green"]', 'class', 'font-semibold')
        ->assertAttribute('[data-color-filter][data-option-label="Sage green"]', 'data-state', 'checked')
        ->assertAttribute('[data-color-filter][data-option-label="Dusty pink"]', 'data-state', 'unchecked')
        ->click('[data-color-filter=all]')
        ->assertSeeIn('[data-filter=color]', 'Colour')
        ->assertCount('[data-frame-card]', 2)
        ->assertNoJavaScriptErrors();
});

it('shows the colours of each frame on its card, a single one named', function () {
    Frame::factory()->published()->withColors('Sage green')->create(['name' => 'Sauge']);
    Frame::factory()->published()->withColors('Sage green', 'Neon')->create(['name' => 'Duo']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertPresent('[data-frame-card="Sauge"] [data-frame-color][data-option-label="Sage green"]')
        ->assertSeeIn('[data-frame-card="Sauge"] [data-frame-color][data-option-label="Sage green"]', 'Sage green')
        ->assertPresent('[data-frame-card="Duo"] [data-frame-color][data-option-label="Neon"] [title="Neon"]')
        ->assertPresent('[data-frame-card="Duo"] [data-frame-color][data-option-label="Sage green"] [title="Sage green"]')
        ->assertDontSeeIn('[data-frame-card="Duo"] [data-frame-color][data-option-label="Neon"]', 'Neon')
        ->assertNoJavaScriptErrors();
});

it('adds a colour to the selected frames, then takes it away', function () {
    $first = Frame::factory()->published()->withPages()->withColors('Dusty pink')->create(['name' => 'Alpha']);
    $second = Frame::factory()->published()->withPages()->withColors('Blue')->create(['name' => 'Beta']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[aria-label="Select Alpha"]')
        ->click('[aria-label="Select Beta"]')
        ->click('[data-bulk-bar] >> text=Colours')
        ->click('[role=menuitem] >> text="Sage green"')
        ->assertPresent('[data-frame-card="Beta"] [data-frame-color][data-option-label="Sage green"]')
        ->assertPresent('[data-frame-card="Alpha"] [data-frame-color][data-option-label="Sage green"]')
        ->assertPresent('[data-frame-card="Alpha"] [data-frame-color][data-option-label="Dusty pink"]');

    $page->navigate(route('admin.frames.index'))
        ->assertPresent('[data-frame-card="Alpha"] [data-frame-color][data-option-label="Sage green"]')
        ->assertNoJavaScriptErrors();

    expect($first->refresh()->colors->pluck('label')->all())->toBe(['Sage green', 'Dusty pink'])
        ->and($second->refresh()->colors->pluck('label')->all())->toBe(['Sage green', 'Blue']);

    $page->click('[aria-label="Select Alpha"]')
        ->click('[aria-label="Select Beta"]')
        ->click('[data-bulk-bar] >> text=Colours')
        ->click('[role=menuitem] >> text="Sage green"')
        ->assertMissing('[data-frame-card="Alpha"] [data-frame-color][data-option-label="Sage green"]')
        ->assertMissing('[data-frame-card="Beta"] [data-frame-color][data-option-label="Sage green"]');

    // The page serves the request while it waits.
    for ($tries = 0; $tries < 50 && $first->refresh()->colors->contains('label', 'Sage green'); $tries++) {
        $page->wait(0.1);
    }

    expect($first->refresh()->colors->pluck('label')->all())->toBe(['Dusty pink']);
});

it('adds, renames and removes colours from the filter menu', function () {
    $neon = Frame::factory()->published()->withPages()->withColors('Neon')->create(['name' => 'Fluo']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=color]')
        ->click('[data-manage=color]')
        ->assertSee('The values frames can carry, in the order shown everywhere.')
        ->fill('[data-option-row="Blue"] [aria-label^="Name of"]', 'Ocean')
        ->click('[role=dialog] >> text="Add a colour"')
        ->fill('[data-option-row=""] [aria-label^="Name of"]', 'Mint')
        ->fill('[data-option-row="Mint"] [aria-label="Hex code"]', '#A8E6CF')
        ->click('[aria-label="Remove Neon"]')
        ->assertSeeIn('[data-back-to-review]', '1 frame goes back to review.')
        ->click('[role=dialog] >> text="Save"')
        ->assertSee('Colours saved, 1 frame back to review')
        ->assertMissing('[role=dialog]')
        ->click('[data-filter=color]')
        ->assertPresent('[data-color-filter][data-option-label="Ocean"]')
        ->assertPresent('[data-color-filter][data-option-label="Mint"]')
        ->assertMissing('[data-color-filter][data-option-label="Neon"]')
        ->keys('[data-color-filter=all]', 'Escape')
        ->assertSeeIn('[data-tab-count=review]', '1')
        ->assertNoJavaScriptErrors();

    expect(FrameOption::query()->where('label', 'Mint')->value('hex'))->toBe('#a8e6cf')
        ->and($neon->refresh()->status->value)->toBe('pending');
});

it('reorders themes by dragging', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=theme]')
        ->click('[data-manage=theme]')
        ->assertAttributeDoesntContain('[data-option-row="Minimalist"]', 'class', 'bg-background')
        ->drag('[aria-label="Reorder Minimalist"]', '[aria-label="Reorder Boho & nature"]')
        ->assertScript("document.querySelector('[role=dialog] ul').scrollLeft === 0")
        // dnd-kit swallows the first click right after a drop.
        ->wait(0.3)
        ->click('[role=dialog] >> text="Save"')
        ->assertSee('Themes saved')
        ->assertNoJavaScriptErrors();

    expect(FrameOption::query()->ofKind(FrameOptionKind::Theme)->pluck('label')->first())->toBe('Minimalist');

    $page->click('[data-filter=theme]')
        ->assertPresent('[data-theme-filter][data-option-label="Minimalist"]');
});

it('discards the draft on cancel', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->fill('[data-option-row="Wedding"] [aria-label^="Name of"]', 'Marriage')
        ->click('[role=dialog] >> text="Cancel"')
        ->assertMissing('[role=dialog]')
        ->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->assertPresent('[data-option-row="Wedding"]')
        ->assertMissing('[data-option-row="Marriage"]')
        ->assertNoJavaScriptErrors();
});

it('shows the validation errors under the row', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->fill('[data-option-row="Wedding"] [aria-label^="Name of"]', '')
        ->click('[role=dialog] >> text="Save"')
        ->assertSeeIn('[data-option-row=""]', 'required')
        ->assertVisible('[role=dialog]')
        ->assertNoJavaScriptErrors();

    expect(FrameOption::query()->where('label', 'Wedding')->exists())->toBeTrue();
});

it('announces a published frame without background that loses one of its two categories', function () {
    $frame = Frame::factory()->published()->withCategories('Wedding', 'Party')->create(['name' => 'Bare']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->click('[aria-label="Remove Party"]')
        ->assertSeeIn('[data-back-to-review]', '1 frame goes back to review.')
        ->click('[role=dialog] >> text="Save"')
        ->assertSee('Events saved, 1 frame back to review')
        ->assertNoJavaScriptErrors();

    expect($frame->refresh()->status->value)->toBe('pending');
});

it('keeps the dialog and its draft on Escape during a keyboard drag, and clears the errors once rows move', function () {
    $page = browserPage(fn () => visit(route('admin.frames.index')));

    // dnd-kit listens for the keys of a drag from the task after the one picking the row up, and finds the row under
    // the dragged one at the next render: each pick-up and each move gets a short pause.
    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->fill('[data-option-row="Wedding"] [aria-label^="Name of"]', '')
        ->assertPresent('[aria-label="Reorder new option"]')
        ->click('[role=dialog] >> text="Save"')
        ->assertSeeIn('[data-option-row=""]', 'required')
        ->keys('[aria-label="Reorder Birthday"]', 'Enter')
        ->wait(0.2)
        ->keys('[aria-label="Reorder Birthday"]', ['ArrowUp', 'Escape'])
        ->assertVisible('[role=dialog]')
        ->assertSeeIn('[data-option-row=""]', 'required')
        ->keys('[aria-label="Reorder Birthday"]', 'Enter')
        ->wait(0.2)
        ->keys('[aria-label="Reorder Birthday"]', 'ArrowUp')
        ->wait(0.2)
        ->keys('[aria-label="Reorder Birthday"]', 'Enter')
        ->assertDontSeeIn('[data-option-row=""]', 'required')
        ->assertVisible('[role=dialog]')
        ->assertNoJavaScriptErrors();

    expect(FrameOption::query()->ofKind(FrameOptionKind::Category)->pluck('label')->take(2)->all())->toBe(['Wedding', 'Birthday']);
});

it('gives events a line of help and themes a sample frame for the clients’ questionnaire', function () {
    $sample = Frame::factory()->published()->withPages()->create(['name' => 'Eucalyptus']);
    Frame::factory()->create(['name' => 'Pas publié']);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->fill('[data-option-row="Wedding"] [aria-label="Help for Wedding"]', 'Cérémonie, cocktail, soirée')
        ->click('[role=dialog] >> text="Save"')
        ->assertMissing('[role=dialog]')
        ->click('[data-filter=theme]')
        ->click('[data-manage=theme]')
        ->assertDontSeeIn('[data-option-row="Boho & nature"] select', 'Pas publié')
        ->select('[data-option-row="Boho & nature"] select', $sample->uuid)
        ->click('[role=dialog] >> text="Save"')
        ->assertMissing('[role=dialog]')
        ->assertNoJavaScriptErrors();

    expect(FrameOption::query()->where('label', 'Wedding')->value('help'))->toBe('Cérémonie, cocktail, soirée')
        ->and(FrameOption::query()->where('label', 'Boho & nature')->value('sample_frame_id'))->toBe($sample->id);
});
