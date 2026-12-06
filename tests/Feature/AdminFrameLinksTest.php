<?php

use App\Enums\FrameOrientation;
use App\Models\Frame;
use App\Models\FrameLink;
use App\Models\FrameRequest;
use App\Models\User;
use App\Services\Notion\NotionPage;
use App\Services\Notion\NotionPages;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function rentalPage(): NotionPage
{
    return new NotionPage('p1', 'Mariage Pinel', 'https://notion.so/p1');
}

it('lists the links, newest first, with their stats and the link to send', function () {
    $older = FrameLink::factory()->create(['created_at' => now()->subDay()]);
    $newer = FrameLink::factory()->create([
        'client_name' => 'Camille Martin',
        'client_email' => 'camille@example.com',
        'orientation' => FrameOrientation::Landscape,
    ]);
    $this->travelTo(now()->startOfSecond());
    $newer->recordVisit();
    $newer->favoriteFrames()->attach(Frame::factory()->count(2)->create());
    $request = FrameRequest::factory()->for($newer)->create(['mode' => 'favorites', 'comment' => 'Les deux me plaisent.']);
    $request->frames()->attach(Frame::factory()->create(['name' => 'Arche dorée']), ['position' => 0]);

    $this->get(route('admin.frame-links.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/frame-links/index')
            ->has('rows', 2)
            ->where('rows.0.id', $newer->id)
            ->where('rows.0.client_name', 'Camille Martin')
            ->where('rows.0.client_email', 'camille@example.com')
            ->where('rows.0.orientation', 'landscape')
            ->where('rows.0.views', 1)
            ->where('rows.0.favorites', 2)
            ->where('rows.1.favorites', 0)
            ->where('rows.0.requests.0.mode', 'favorites')
            ->where('rows.0.requests.0.frames', ['Arche dorée'])
            ->where('rows.0.requests.0.comment', 'Les deux me plaisent.')
            ->where('rows.1.requests', [])
            ->where('rows.0.last_visited_at', now()->toIso8601String())
            ->where('rows.0.public_url', url('/cadres/'.$newer->token))
            ->where('rows.0.notion_link.page', null)
            ->where('rows.1.id', $older->id)
            ->where('notion_enabled', false)
            ->has('parties')
        );
});

it('creates a link', function () {
    $this->post(route('admin.frame-links.store'), [
        'client_name' => 'Camille Martin',
        'client_email' => 'camille@example.com',
        'orientation' => 'portrait',
    ])->assertRedirect(route('admin.frame-links.index'));

    $link = FrameLink::sole();

    expect($link->only('client_name', 'client_email', 'orientation'))
        ->toBe(['client_name' => 'Camille Martin', 'client_email' => 'camille@example.com', 'orientation' => FrameOrientation::Portrait])
        ->and($link->token)->toHaveLength(48);
});

it('creates a link tied to the notion page read back from notion', function () {
    config()->set('services.notion.token', 'secret_test');
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(rentalPage()));

    $this->post(route('admin.frame-links.store'), [
        'client_name' => 'Camille Martin',
        'client_email' => 'camille@example.com',
        'orientation' => 'portrait',
        'notion_page_id' => 'p1',
    ])->assertRedirect(route('admin.frame-links.index'));

    expect(FrameLink::sole()->notionLink->only('page_id', 'title'))->toBe(['page_id' => 'p1', 'title' => 'Mariage Pinel']);
});

it('creates nothing when the notion page cannot be found', function () {
    config()->set('services.notion.token', 'secret_test');
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->andThrow(new RuntimeException('gone')));

    $this->post(route('admin.frame-links.store'), [
        'client_name' => 'Camille Martin',
        'client_email' => 'camille@example.com',
        'orientation' => 'portrait',
        'notion_page_id' => 'p1',
    ])->assertSessionHasErrors('notion_page_id');

    expect(FrameLink::count())->toBe(0);
});

it('validates the client and the orientation', function () {
    $this->post(route('admin.frame-links.store'), [
        'client_name' => '',
        'client_email' => 'not an email',
        'orientation' => 'square',
    ])->assertSessionHasErrors(['client_name', 'client_email', 'orientation']);

    expect(FrameLink::count())->toBe(0);
});

it('updates a link and keeps its token and stats', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Portrait]);
    $link->recordVisit();
    $token = $link->token;

    $this->put(route('admin.frame-links.update', $link), [
        'client_name' => 'Camille Durand',
        'client_email' => 'camille.durand@example.com',
        'orientation' => 'landscape',
    ])->assertRedirect(route('admin.frame-links.index'));

    $link->refresh();

    expect($link->client_name)->toBe('Camille Durand')
        ->and($link->client_email)->toBe('camille.durand@example.com')
        ->and($link->orientation)->toBe(FrameOrientation::Landscape)
        ->and($link->token)->toBe($token)
        ->and($link->views)->toBe(1);
});

it('links a frame link to its notion page', function () {
    config()->set('services.notion.token', 'secret_test');
    $this->mock(NotionPages::class, fn ($mock) => $mock->shouldReceive('find')->with('p1')->andReturn(rentalPage()));
    $link = FrameLink::factory()->create();

    $this->put(route('admin.frame-links.notion-page', $link), ['page_id' => 'p1'])->assertRedirect();

    expect($link->fresh()->notionLink->page_id)->toBe('p1');
});

it('keeps the frame links behind the login', function () {
    auth()->logout();

    $this->get(route('admin.frame-links.index'))->assertRedirect(route('login'));
    $this->post(route('admin.frame-links.store'))->assertRedirect(route('login'));
});
