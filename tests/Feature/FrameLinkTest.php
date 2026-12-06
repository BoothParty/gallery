<?php

use App\Enums\FrameOrientation;
use App\Models\FrameLink;
use App\Models\NotionLink;
use App\Services\Notion\NotionPage;
use Illuminate\Support\Str;

it('gets a unique unguessable token and a public uuid', function () {
    [$first, $second] = FrameLink::factory()->count(2)->create();

    expect($first->token)->toHaveLength(48)
        ->and($first->token)->not->toBe($second->token)
        ->and(Str::isUuid($first->uuid))->toBeTrue()
        ->and($first->id)->toBeInt();
});

it('keeps the token out of serialization', function () {
    expect(FrameLink::factory()->create()->toArray())->not->toHaveKey('token');
});

it('keeps the orientation of the booked booth', function () {
    $link = FrameLink::factory()->create(['orientation' => FrameOrientation::Landscape]);

    expect($link->fresh()->orientation)->toBe(FrameOrientation::Landscape);
});

it('counts each visit and remembers the last one', function () {
    $link = FrameLink::factory()->create();

    expect($link->views)->toBe(0)
        ->and($link->last_visited_at)->toBeNull();

    $this->travelTo(now()->startOfSecond());
    $link->recordVisit();
    $link->recordVisit();

    expect($link->fresh()->views)->toBe(2)
        ->and($link->fresh()->last_visited_at->equalTo(now()))->toBeTrue();
});

it('links to a notion page and drops the link when deleted', function () {
    $link = FrameLink::factory()->create();
    $link->linkNotionPage(new NotionPage('page-1', 'Mariage Pinel', 'https://www.notion.so/page1'));

    expect($link->notionLink->page_id)->toBe('page-1');

    $link->delete();

    expect(NotionLink::count())->toBe(0);
});
