<?php

use App\Models\Frame;
use App\Models\FramePage;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists every frame with its pages, newest first', function () {
    $older = Frame::factory()->withPages()->published()->create(['created_at' => now()->subDay()]);
    $newer = Frame::factory()->create(['name' => 'Eucalyptus', 'categories' => []]);
    FramePage::factory()->for($newer)->create(['position' => 0, 'photo_slots' => 1]);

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
            ->where('frames.0.pages.0.variant', null)
            ->where('frames.0.pages.0.image_url', null)
            ->where('frames.1.id', $older->uuid)
            ->where('frames.1.can_be_published', true)
            ->where('frames.1.missing_variants', [])
            ->where('frames.1.canva.edit_url', $older->canva_edit_url)
            ->has('frames.1.pages', 2));
});

it('renders an empty library', function () {
    $this->get(route('admin.frames.index'))
        ->assertInertia(fn ($page) => $page->has('frames', 0));
});

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('admin.frames.index'))->assertRedirect(route('login'));
});
