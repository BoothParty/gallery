<?php

use App\Jobs\SyncCanvaFrames;
use App\Models\CanvaConnection;
use App\Models\Frame;
use App\Models\FramePage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists every frame with its pages, newest first', function () {
    $older = Frame::factory()->withPages()->published()->create(['created_at' => now()->subDay()]);
    $newer = Frame::factory()->create(['name' => 'Eucalyptus', 'categories' => []]);
    FramePage::factory()->for($newer)->create(['position' => 0]);

    $this->get(route('admin.frames.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/frames/index')
            ->has('frames', 2)
            ->where('frames.0.id', $newer->uuid)
            ->where('frames.0.name', 'Eucalyptus')
            ->where('frames.0.status', 'pending')
            ->where('frames.0.can_be_published', false)
            ->where('frames.0.missing_variants', ['x1', 'x4'])
            ->where('frames.0.slots', ['background' => ['x1' => null, 'x4' => null], 'overlay' => ['x1' => null, 'x4' => null]])
            ->missing('frames.0.pages.0.variant')
            ->where('frames.0.pages.0.image_url', null)
            ->where('frames.1.id', $older->uuid)
            ->where('frames.1.can_be_published', true)
            ->where('frames.1.missing_variants', [])
            ->where('frames.1.canva.edit_url', $older->canva_edit_url)
            ->where('frames.1.slots.background.x4', $older->pages[1]->id)
            ->has('frames.1.pages', 2));
});

it('sends the sample photos of each orientation and variant from the config', function () {
    config(['frames.sample_photos.portrait.x4' => 'images/frames/autre.png']);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('samplePhotos.portrait.x1', asset('images/frames/sample-portrait-x1.png'))
            ->where('samplePhotos.portrait.x4', asset('images/frames/autre.png'))
            ->where('samplePhotos.landscape.x1', asset('images/frames/sample-landscape-x1.png'))
            ->where('samplePhotos.landscape.x4', asset('images/frames/sample-landscape-x4.png')));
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

it('sends a signed URL for the pages already downloaded', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => "frames/{$frame->uuid}/0.png", 'transparent_image_path' => "frames/{$frame->uuid}/0-transparent.png"]);
    FramePage::factory()->for($frame)->create(['position' => 1]);

    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page
            ->where('frames.0.pages.0.image_url', fn ($url) => str_contains($url, "frames/{$frame->uuid}/0.png"))
            ->where('frames.0.pages.0.transparent_image_url', fn ($url) => str_contains($url, "frames/{$frame->uuid}/0-transparent.png"))
            ->where('frames.0.pages.1.image_url', null)
            ->where('frames.0.pages.1.transparent_image_url', null));
});
