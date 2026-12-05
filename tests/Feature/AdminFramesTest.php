<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Http\Requests\BulkUpdateFramesRequest;
use App\Http\Requests\UpdateFrameRequest;
use App\Jobs\ComposeFramePreviews;
use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Models\FramePage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake([ComposeFramePreviews::class]);
});

it('lists every frame with its pages, newest first', function () {
    $older = Frame::factory()->withPages()->published()->create(['created_at' => now()->subDay()]);
    $newer = Frame::factory()->withCategories()->create(['name' => 'Eucalyptus']);
    FramePage::factory()->for($newer)->create(['position' => 0]);

    $this->get(route('admin.frames.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/frames/index')
            ->has('frames', 2)
            ->where('frames.0.id', $newer->uuid)
            ->where('frames.0.name', 'Eucalyptus')
            ->where('frames.0.status', 'pending')
            ->where('frames.0.slots', ['background' => ['x1' => null, 'x4' => null], 'overlay' => ['x1' => null, 'x4' => null]])
            ->missing('frames.0.pages.0.variant')
            ->where('frames.0.pages.0.thumbnail_url', null)
            ->where('frames.1.id', $older->uuid)
            ->missing('frames.1.can_be_published')
            ->missing('frames.1.missing_variants')
            ->missing('frames.1.published_at')
            ->missing('frames.1.canva.design_id')
            ->where('frames.1.canva.edit_url', $older->canva_edit_url)
            ->where('frames.1.slots.background.x4', $older->pages[1]->id)
            ->has('frames.1.pages', 2));
});

it('sends the sample photos of each orientation and variant from the config', function () {
    config(['frames.sample_photos.portrait.x4' => 'images/frames/autre.png']);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('samplePhotos.portrait.x1', asset('images/frames/sample-portrait-x1.webp'))
            ->where('samplePhotos.portrait.x4', asset('images/frames/autre.png'))
            ->where('samplePhotos.landscape.x1', asset('images/frames/sample-landscape-x1.webp'))
            ->where('samplePhotos.landscape.x4', asset('images/frames/sample-landscape-x4.webp')));
});

it('renders an empty library', function () {
    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page->has('frames', 0));
});

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('admin.frames.index'))->assertRedirect(route('login'));
});

it('tells the page whether Canva is configured and connected', function () {
    config(['services.canva.client_id' => 'OC-test']);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('canva.enabled', true)
            ->where('canva.connected', false)
            ->where('canva.syncing', false)
            ->where('canva.last_synced_at', null));

    CanvaConnection::factory()->create(['last_synced_at' => now()]);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('canva.connected', true)
            ->where('canva.last_synced_at', fn ($date) => $date !== null));
});

it('says Canva is disabled without a client id', function () {
    config(['services.canva.client_id' => null]);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page->where('canva.enabled', false));
});

it('queues a sync from the Sync button and says it is running', function () {
    config(['services.canva.client_id' => 'OC-test']);
    CanvaConnection::factory()->create();
    Queue::fake();

    $this->post(route('admin.frames.sync'))->assertRedirect(route('admin.frames.index'));

    Queue::assertPushed(SyncCanvaFrames::class);
    expect(Cache::has(SyncCanvaFrames::FLAG))->toBeTrue();
    $this->get(route('admin.frames.index'))->assertInertia(fn ($page) => $page->where('canva.syncing', true));
});

it('refuses to sync without a connection, or without Canva', function () {
    config(['services.canva.client_id' => 'OC-test']);
    Queue::fake();

    $this->post(route('admin.frames.sync'))->assertStatus(409);

    config(['services.canva.client_id' => null]);
    $this->post(route('admin.frames.sync'))->assertNotFound();

    Queue::assertNothingPushed();
});

it('sends the thumbnail of every page, and of the transparent version of overlays only', function () {
    $frame = Frame::factory()->create();
    $background = FramePage::factory()->for($frame)->downloaded('frames/0')->create(['position' => 0]);
    $overlay = FramePage::factory()->for($frame)->downloaded('frames/1')->create(['position' => 1]);
    FramePage::factory()->for($frame)->downloaded('frames/2')->create(['position' => 2]);
    FramePage::factory()->for($frame)->create(['position' => 3]);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $background);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $overlay);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.pages.0.thumbnail_url', fn ($url) => str_contains($url, 'frames/0-thumb.webp'))
            ->where('frames.0.pages.0.transparent_thumbnail_url', null)
            ->missing('frames.0.pages.0.image_url')
            ->missing('frames.0.pages.0.transparent_image_url')
            ->where('frames.0.pages.1.thumbnail_url', fn ($url) => str_contains($url, 'frames/1-thumb.webp'))
            ->where('frames.0.pages.1.transparent_thumbnail_url', fn ($url) => str_contains($url, 'frames/1-transparent-thumb.webp'))
            ->missing('frames.0.pages.1.transparent_image_url')
            ->where('frames.0.pages.2.thumbnail_url', fn ($url) => str_contains($url, 'frames/2-thumb.webp'))
            ->where('frames.0.pages.2.transparent_thumbnail_url', null)
            ->where('frames.0.pages.3.thumbnail_url', null));
});

it('sends the full images in place of thumbnails not made yet', function () {
    $frame = Frame::factory()->create();
    $overlay = FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/0.png', 'transparent_image_path' => 'frames/0-transparent.png']);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $overlay);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.pages.0.thumbnail_url', fn ($url) => str_contains($url, 'frames/0.png'))
            ->where('frames.0.pages.0.transparent_thumbnail_url', fn ($url) => str_contains($url, 'frames/0-transparent.png')));
});

it('saves the name and format of a frame', function () {
    $frame = Frame::factory()->create(['name' => 'Ancien', 'orientation' => FrameOrientation::Portrait]);

    $this->patch(route('admin.frames.update', $frame), ['name' => '  Nouveau  ', 'orientation' => 'landscape'])
        ->assertRedirect(route('admin.frames.index'));

    $frame->refresh();
    expect($frame->name)->toBe('Nouveau')
        ->and($frame->orientation)->toBe(FrameOrientation::Landscape);
});

it('adds and removes one category at a time, whatever order the requests arrive in', function () {
    [$wedding, $birthday, $party] = [frameOptionId('Wedding'), frameOptionId('Birthday'), frameOptionId('Party')];
    $frame = Frame::factory()->withCategories('Wedding')->create();

    $this->patch(route('admin.frames.update', $frame), ['add_category' => $party])->assertSessionHasNoErrors();
    $this->patch(route('admin.frames.update', $frame), ['add_category' => $birthday]);
    $this->patch(route('admin.frames.update', $frame), ['add_category' => $party]);
    $this->patch(route('admin.frames.update', $frame), ['remove_category' => $wedding]);

    expect($frame->refresh()->categories->modelKeys())->toBe([$birthday, $party]);
});

it('only touches the fields it is sent', function () {
    $frame = Frame::factory()->withCategories('Wedding')->create(['name' => 'Garde']);

    $this->patch(route('admin.frames.update', $frame), ['remove_category' => frameOptionId('Wedding')])->assertSessionHasNoErrors();

    expect($frame->refresh()->name)->toBe('Garde')->and($frame->categories)->toBeEmpty();
});

it('hides a frame from clients and shows it again', function () {
    $frame = Frame::factory()->create();

    $this->patch(route('admin.frames.update', $frame), ['hidden' => true]);
    expect($frame->refresh()->isHidden())->toBeTrue();

    $this->patch(route('admin.frames.update', $frame), ['hidden' => false]);
    expect($frame->refresh()->isHidden())->toBeFalse();
});

it('places pages one slot change at a time, in the order sent', function () {
    $frame = Frame::factory()->create();
    [$first, $second] = FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [
        ['layer' => 'background', 'variant' => 'x1', 'page_id' => $first->id],
        ['layer' => 'background', 'variant' => 'x4', 'page_id' => $first->id],
        ['layer' => 'overlay', 'variant' => 'x4', 'page_id' => $second->id],
    ]])->assertSessionHasNoErrors();

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Quad))->toBe($second->id);

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [
        ['layer' => 'overlay', 'variant' => 'x4', 'page_id' => null],
        ['layer' => 'overlay', 'variant' => 'x1', 'page_id' => $first->id],
    ]])->assertSessionHasNoErrors();

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Quad))->toBeNull();
});

it('keeps both of two quick drops, whatever order they reach the server in', function () {
    $frame = Frame::factory()->create();
    [$first, $second] = FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [['layer' => 'background', 'variant' => 'x4', 'page_id' => $second->id]]]);
    $this->patch(route('admin.frames.update', $frame), ['assignments' => [['layer' => 'background', 'variant' => 'x1', 'page_id' => $first->id]]]);

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($first->id)
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($second->id);
});

it('refuses a page of another frame, or an unknown slot', function () {
    $frame = Frame::factory()->create();
    $page = FramePage::factory()->for($frame)->create(['position' => 0]);
    $foreign = FramePage::factory()->create();

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [
        ['layer' => 'background', 'variant' => 'x1', 'page_id' => $page->id],
        ['layer' => 'background', 'variant' => 'x4', 'page_id' => $foreign->id],
    ]])->assertSessionHasErrors('assignments.1.page_id');

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [['layer' => 'side', 'variant' => 'x2', 'page_id' => $page->id]]])
        ->assertSessionHasErrors(['assignments.0.layer', 'assignments.0.variant']);

    expect($frame->refresh()->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBeNull();
});

it('keeps a published frame publishable', function () {
    $wedding = frameOptionId('Wedding');
    $frame = Frame::factory()->withPages()->published()->withCategories('Wedding')->create(['name' => 'Garde']);
    $error = ['frame' => 'The frame “Garde” needs a category, a colour, a theme and a background page to stay in the library.'];

    $this->patch(route('admin.frames.update', $frame), ['remove_category' => $wedding])->assertSessionHasErrors($error);
    $this->patch(route('admin.frames.update', $frame), ['assignments' => [
        ['layer' => 'background', 'variant' => 'x1', 'page_id' => null],
        ['layer' => 'background', 'variant' => 'x4', 'page_id' => null],
    ]])->assertSessionHasErrors($error);
    $this->patch(route('admin.frames.bulk-update'), ['frames' => [$frame->uuid], 'remove_category' => $wedding])->assertSessionHasErrors($error);

    $frame->refresh();
    expect($frame->categories->modelKeys())->toBe([$wedding])
        ->and($frame->missingVariants())->toBe([]);

    $this->patch(route('admin.frames.update', $frame), ['assignments' => [['layer' => 'background', 'variant' => 'x4', 'page_id' => null]]])
        ->assertSessionHasNoErrors();
});

it('refuses an empty name or an unknown category', function () {
    $frame = Frame::factory()->create(['name' => 'Garde']);

    $this->patch(route('admin.frames.update', $frame), ['name' => '   '])->assertSessionHasErrors('name');
    $this->patch(route('admin.frames.update', $frame), ['add_category' => 'nope'])->assertSessionHasErrors('add_category');

    expect($frame->refresh()->name)->toBe('Garde');
});

it('finds frames by uuid and keeps guests out of updates', function () {
    $frame = Frame::factory()->create();

    $this->patch(route('admin.frames.update', $frame->id), ['name' => 'X'])->assertNotFound();

    auth()->logout();
    $this->patch(route('admin.frames.update', $frame), ['name' => 'X'])->assertRedirect(route('login'));
});

it('writes the page slots through assignPage only', function () {
    expect(Frame::make(['x1_background_page_id' => 3])->x1_background_page_id)->toBeNull();
});

it('publishes a frame, ignores it, and sends it back to review', function () {
    $frame = Frame::factory()->withPages()->withCategories('Wedding')->create();

    $this->post(route('admin.frames.publish', $frame))->assertRedirect(route('admin.frames.index'));
    expect($frame->refresh()->status)->toBe(FrameStatus::Published);

    $this->post(route('admin.frames.ignore', $frame))->assertRedirect(route('admin.frames.index'));
    expect($frame->refresh()->status)->toBe(FrameStatus::Ignored);

    $this->post(route('admin.frames.requeue', $frame))->assertRedirect(route('admin.frames.index'));
    expect($frame->refresh()->status)->toBe(FrameStatus::Pending);
});

it('says why a frame cannot be published', function () {
    $frame = Frame::factory()->withCategories()->create(['name' => 'Vide']);

    $this->post(route('admin.frames.publish', $frame))
        ->assertSessionHasErrors(['frame' => 'The frame “Vide” needs a category, a colour, a theme and a background page before it is published.']);

    expect($frame->refresh()->status)->toBe(FrameStatus::Pending);
});

it('changes the selected frames in bulk', function () {
    [$wedding, $party] = [frameOptionId('Wedding'), frameOptionId('Party')];
    [$first, $second] = Frame::factory()->count(2)->withCategories('Wedding')->create(['orientation' => FrameOrientation::Portrait]);
    $other = Frame::factory()->withCategories()->create();
    $ids = [$first->uuid, $second->uuid];

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'add_category' => $party])->assertRedirect(route('admin.frames.index'));
    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'add_category' => $party]);
    expect($first->refresh()->categories->modelKeys())->toBe([$wedding, $party])
        ->and($other->refresh()->categories)->toBeEmpty();

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'remove_category' => $wedding]);
    expect($second->refresh()->categories->modelKeys())->toBe([$party]);

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'orientation' => 'landscape']);
    expect($first->refresh()->orientation)->toBe(FrameOrientation::Landscape);

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'hidden' => true]);
    expect($first->refresh()->isHidden())->toBeTrue()->and($other->refresh()->isHidden())->toBeFalse();

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'hidden' => false]);
    expect($second->refresh()->isHidden())->toBeFalse();
});

it('asks for exactly one bulk change on known frames', function () {
    $frame = Frame::factory()->create();

    $this->patch(route('admin.frames.bulk-update'), ['frames' => [$frame->uuid]])->assertSessionHasErrors();
    $this->patch(route('admin.frames.bulk-update'), ['frames' => [$frame->uuid], 'hidden' => true, 'orientation' => 'landscape'])->assertSessionHasErrors();
    $this->patch(route('admin.frames.bulk-update'), ['frames' => ['inconnu'], 'hidden' => true])->assertSessionHasErrors('frames.0');
    $this->patch(route('admin.frames.bulk-update'), ['frames' => [], 'hidden' => true])->assertSessionHasErrors('frames');

    expect($frame->refresh()->isHidden())->toBeFalse();
});

it('sends the options, in their order, with the frames', function () {
    $frame = Frame::factory()->withCategories('Party', 'Wedding')->withColor('Terracotta')->withTheme('Festive & colourful')->create();
    FrameOption::find(frameOptionId('Wedding'))->update(['position' => 99]);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->has('options.categories', 6)
            ->where('options.categories.0', ['id' => frameOptionId('Birthday'), 'label' => 'Birthday', 'help' => null])
            ->where('options.categories.5', ['id' => frameOptionId('Wedding'), 'label' => 'Wedding', 'help' => null])
            ->has('options.colors', 10)
            ->where('options.colors.1', ['id' => frameOptionId('Sage green'), 'label' => 'Sage green', 'hex' => '#8a9b7a'])
            ->has('options.themes', 5)
            ->where('options.themes.0', ['id' => frameOptionId('Boho & nature'), 'label' => 'Boho & nature', 'sample_frame' => null])
            ->missing('colors')
            ->missing('themes')
            ->where('frames.0.id', $frame->uuid)
            ->where('frames.0.categories', [frameOptionId('Party'), frameOptionId('Wedding')])
            ->where('frames.0.color', frameOptionId('Terracotta'))
            ->where('frames.0.theme', frameOptionId('Festive & colourful')));
});

it('sets the colour and theme of a frame, the last one sent winning', function () {
    $frame = Frame::factory()->unclassified()->create();

    $this->patch(route('admin.frames.update', $frame), ['color' => frameOptionId('Sage green')])->assertSessionHasNoErrors();
    $this->patch(route('admin.frames.update', $frame), ['color' => frameOptionId('Neon')]);
    $this->patch(route('admin.frames.update', $frame), ['theme' => frameOptionId('Boho & nature')]);

    expect($frame->refresh()->color->label)->toBe('Neon')->and($frame->theme->label)->toBe('Boho & nature');

    $this->patch(route('admin.frames.update', $frame), ['color' => null])->assertSessionHasNoErrors();
    expect($frame->refresh()->color)->toBeNull();
});

it('refuses an unknown colour or theme', function () {
    $frame = Frame::factory()->withColor('Dusty pink')->withTheme('Minimalist')->create();

    $this->patch(route('admin.frames.update', $frame), ['color' => 'violet'])->assertSessionHasErrors('color');
    $this->patch(route('admin.frames.update', $frame), ['theme' => 999999])->assertSessionHasErrors('theme');

    expect($frame->refresh()->color->label)->toBe('Dusty pink')->and($frame->theme->label)->toBe('Minimalist');
});

it('refuses an option of another kind or one that no longer exists', function () {
    $frame = Frame::factory()->withCategories('Wedding')->withColor('Dusty pink')->withTheme('Minimalist')->create();
    $deleted = FrameOption::factory()->category()->create();
    $deleted->delete();

    $this->patch(route('admin.frames.update', $frame), ['color' => frameOptionId('Boho & nature')])->assertSessionHasErrors('color');
    $this->patch(route('admin.frames.update', $frame), ['theme' => frameOptionId('Blue')])->assertSessionHasErrors('theme');
    $this->patch(route('admin.frames.update', $frame), ['add_category' => $deleted->id])->assertSessionHasErrors('add_category');
    $this->patch(route('admin.frames.update', $frame), ['remove_category' => frameOptionId('Neon')])->assertSessionHasErrors('remove_category');
    $this->patch(route('admin.frames.bulk-update'), ['frames' => [$frame->uuid], 'color' => frameOptionId('Wedding')])->assertSessionHasErrors('color');
    $this->patch(route('admin.frames.bulk-update'), ['frames' => [$frame->uuid], 'add_category' => $deleted->id])->assertSessionHasErrors('add_category');

    $frame->refresh();
    expect($frame->color->label)->toBe('Dusty pink')
        ->and($frame->theme->label)->toBe('Minimalist')
        ->and($frame->categories->pluck('label')->all())->toBe(['Wedding']);
});

it('refuses an option deleted between the validation and the save', function (string $field, string $kind, string $request) {
    $frame = Frame::factory()->unclassified()->create();
    $option = FrameOption::factory()->{$kind}()->create();
    $this->app->afterResolving($request, fn () => $option->delete());

    $bulk = $request === BulkUpdateFramesRequest::class;
    $this->patch(
        $bulk ? route('admin.frames.bulk-update') : route('admin.frames.update', $frame),
        $bulk ? ['frames' => [$frame->uuid], $field => $option->id] : [$field => $option->id],
    )->assertSessionHasErrors($field);

    $frame->refresh();
    expect($frame->color_id)->toBeNull()
        ->and($frame->theme_id)->toBeNull()
        ->and($frame->categories)->toBeEmpty();
})->with([
    'colour' => ['color', 'color'],
    'theme' => ['theme', 'theme'],
    'category' => ['add_category', 'category'],
])->with([
    'one frame' => UpdateFrameRequest::class,
    'in bulk' => BulkUpdateFramesRequest::class,
]);

it('refuses to clear the colour or theme of a published frame', function () {
    $frame = Frame::factory()->withPages()->published()->withColor('Dusty pink')->withTheme('Minimalist')->create(['name' => 'Garde']);
    $error = ['frame' => 'The frame “Garde” needs a category, a colour, a theme and a background page to stay in the library.'];

    $this->patch(route('admin.frames.update', $frame), ['color' => null])->assertSessionHasErrors($error);
    $this->patch(route('admin.frames.update', $frame), ['theme' => null])->assertSessionHasErrors($error);

    expect($frame->refresh()->color->label)->toBe('Dusty pink')->and($frame->theme->label)->toBe('Minimalist');
});

it('lets a published frame without colour or theme receive them, one at a time', function () {
    $frame = Frame::factory()->withPages()->published()->unclassified()->withCategories('Wedding')->create(['name' => 'Ancien']);

    $this->patch(route('admin.frames.update', $frame), ['name' => 'Ancien renommé'])->assertSessionHasNoErrors();
    $this->patch(route('admin.frames.update', $frame), ['color' => frameOptionId('Sage green')])->assertSessionHasNoErrors();
    $this->patch(route('admin.frames.update', $frame), ['theme' => frameOptionId('Boho & nature')])->assertSessionHasNoErrors();

    $frame->refresh();

    expect($frame->name)->toBe('Ancien renommé')
        ->and($frame->color->label)->toBe('Sage green')
        ->and($frame->theme->label)->toBe('Boho & nature');
});

it('changes the colour or theme of the selected frames', function () {
    [$rose, $minimal, $night, $festive] = [frameOptionId('Dusty pink'), frameOptionId('Minimalist'), frameOptionId('Night & gold'), frameOptionId('Festive & colourful')];
    [$first, $second] = Frame::factory()->count(2)->withColor('Cream & gold')->withTheme('Elegant & classic')->create();
    $other = Frame::factory()->withColor('Cream & gold')->withTheme('Elegant & classic')->create();
    $ids = [$first->uuid, $second->uuid];

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'color' => $rose])->assertSessionHasNoErrors();
    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'theme' => $minimal])->assertSessionHasNoErrors();

    expect($first->refresh()->color_id)->toBe($rose)->and($first->theme_id)->toBe($minimal)
        ->and($second->refresh()->color_id)->toBe($rose)->and($second->theme_id)->toBe($minimal)
        ->and($other->refresh()->color->label)->toBe('Cream & gold')->and($other->theme->label)->toBe('Elegant & classic');

    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'color' => $night, 'hidden' => true])->assertSessionHasErrors();
    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'color' => $night, 'theme' => $festive])->assertSessionHasErrors();
    $this->patch(route('admin.frames.bulk-update'), ['frames' => $ids, 'color' => null])->assertSessionHasErrors();
    expect($first->refresh()->color_id)->toBe($rose);
});
