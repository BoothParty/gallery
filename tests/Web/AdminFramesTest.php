<?php

use App\Models\Frame;
use App\Models\User;
use Database\Seeders\FrameSeeder;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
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
        ->assertNoJavaScriptErrors();
});

it('filters by category and by an accent-free search', function () {
    $this->seed(FrameSeeder::class);

    $page = browserPage(fn () => visit(route('admin.frames.index')));

    $page->click('[data-category-filter=baptism]')
        ->assertCount('[data-frame-card]', 2)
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
        ->assertSee('No category detected in the Canva title.')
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
