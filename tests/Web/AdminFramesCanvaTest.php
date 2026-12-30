<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Jobs\ComposeFramePreviews;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FramePage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake([ComposeFramePreviews::class]);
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

it('shows library cards as clients see them, with the sample photos and the overlay', function () {
    $complete = Frame::factory()->published()->create(['name' => 'Complet']);
    $background = FramePage::factory()->for($complete)->downloaded('frames/x/0')->create(['position' => 0]);
    $overlay = FramePage::factory()->for($complete)->downloaded('frames/x/1')->create(['position' => 1]);
    $complete->assignPage(FrameLayer::Background, FrameVariant::Single, $background);
    $complete->assignPage(FrameLayer::Overlay, FrameVariant::Single, $overlay);

    $quadOnly = Frame::factory()->published()->landscape()->create(['name' => 'Quatre']);
    $quadBackground = FramePage::factory()->for($quadOnly)->downloaded('frames/y/0')->create(['position' => 0]);
    $quadOnly->assignPage(FrameLayer::Background, FrameVariant::Quad, $quadBackground);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->assertCount('[data-frame-card="Complet"] img', 3)
        ->assertAttributeContains('[data-frame-card="Complet"] img >> nth=0', 'src', '0-thumb.webp')
        ->assertAttributeContains('[data-frame-card="Complet"] img >> nth=1', 'src', 'sample-portrait-x1.webp')
        ->assertAttributeContains('[data-frame-card="Complet"] img >> nth=2', 'src', '1-transparent-thumb.webp')
        ->assertCount('[data-frame-card="Quatre"] img', 2)
        ->assertAttributeContains('[data-frame-card="Quatre"] img >> nth=1', 'src', 'sample-landscape-x4.webp');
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
