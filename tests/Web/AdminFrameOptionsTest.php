<?php

use App\Enums\FrameOptionKind;
use App\Jobs\ComposeFramePreviews;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake([ComposeFramePreviews::class]);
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
    // the dragged one at the next render: each pick-up and each move waits for the page to settle.
    $page->click('[data-filter=category]')
        ->click('[data-manage=category]')
        ->fill('[data-option-row="Wedding"] [aria-label^="Name of"]', '')
        ->assertPresent('[aria-label="Reorder new option"]')
        ->click('[role=dialog] >> text="Save"')
        ->assertSeeIn('[data-option-row=""]', 'required')
        ->keys('[aria-label="Reorder Birthday"]', 'Enter')
        ->settle()
        ->keys('[aria-label="Reorder Birthday"]', ['ArrowUp', 'Escape'])
        ->assertVisible('[role=dialog]')
        ->assertSeeIn('[data-option-row=""]', 'required')
        ->keys('[aria-label="Reorder Birthday"]', 'Enter')
        ->settle()
        ->keys('[aria-label="Reorder Birthday"]', 'ArrowUp')
        ->settle()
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
