<?php

use App\Enums\FrameCategory;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Exceptions\FrameNotPublishable;
use App\Models\Frame;
use App\Models\FramePage;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

it('gets a public uuid, starts pending and has no categories by default', function () {
    $frame = Frame::create(Arr::except(Frame::factory()->raw(), ['categories', 'status']));

    expect(Str::isUuid($frame->uuid))->toBeTrue()
        ->and($frame->fresh()->status)->toBe(FrameStatus::Pending)
        ->and($frame->fresh()->categories)->toBeEmpty();
});

it('refuses a frame without a Canva design', function () {
    Frame::factory()->create(['canva_design_id' => null]);
})->throws(QueryException::class);

it('refuses two frames for the same Canva design', function () {
    Frame::factory()->create(['canva_design_id' => 'DAGabc']);
    Frame::factory()->create(['canva_design_id' => 'DAGabc']);
})->throws(UniqueConstraintViolationException::class);

it('refuses two pages carrying the same variant on one frame', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->single()->create(['position' => 0]);
    FramePage::factory()->for($frame)->single()->create(['position' => 1]);
})->throws(UniqueConstraintViolationException::class);

it('allows several ignored pages and deletes pages with their frame', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    expect($frame->pages)->toHaveCount(2);

    $frame->delete();

    expect(FramePage::count())->toBe(0);
});

it('casts categories to a collection of enums', function () {
    $frame = Frame::factory()->create(['categories' => [FrameCategory::Wedding, FrameCategory::Party]]);

    expect($frame->fresh()->categories->all())->toBe([FrameCategory::Wedding, FrameCategory::Party]);
});

it('publishes a frame with a category and a mapped page', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->publish();

    expect($frame->fresh()->status)->toBe(FrameStatus::Published)
        ->and($frame->fresh()->published_at)->not->toBeNull();
});

it('refuses to publish without a category', function () {
    Frame::factory()->withPages()->create(['categories' => []])->publish();
})->throws(FrameNotPublishable::class);

it('refuses to publish without a mapped page', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0]);

    $frame->publish();
})->throws(FrameNotPublishable::class);

it('keeps the first publication date when published again', function () {
    $frame = Frame::factory()->withPages()->create();

    $this->travelTo('2026-11-01 10:00');
    $frame->publish();
    $this->travelTo('2026-11-20 10:00');
    $frame->requeue();
    $frame->publish();

    expect($frame->fresh()->published_at->toDateString())->toBe('2026-11-01');
});

it('lists the variants without a page', function () {
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->single()->create(['position' => 0]);

    expect($frame->missingVariants())->toBe([FrameVariant::Quad])
        ->and(Frame::factory()->withPages()->create()->missingVariants())->toBe([]);
});

it('moves between pending, published and ignored', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->ignore();
    expect($frame->fresh()->status)->toBe(FrameStatus::Ignored);

    $frame->requeue();
    expect($frame->fresh()->status)->toBe(FrameStatus::Pending);
});

it('shows clients only published frames that are not hidden', function () {
    $visible = Frame::factory()->withPages()->published()->create();
    Frame::factory()->withPages()->published()->hidden()->create();
    Frame::factory()->withPages()->create();
    Frame::factory()->withPages()->ignored()->create();

    expect(Frame::visibleToClients()->pluck('id')->all())->toBe([$visible->id]);
});

it('hides and shows a frame without touching its status', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->hide();
    expect($frame->fresh()->isHidden())->toBeTrue();

    $frame->show();
    expect($frame->fresh()->isHidden())->toBeFalse()
        ->and($frame->fresh()->status)->toBe(FrameStatus::Pending)
        ->and(Frame::visibleToClients()->count())->toBe(0);
});

it('moves a variant to another page, freeing the previous one', function () {
    $frame = Frame::factory()->create();
    $first = FramePage::factory()->for($frame)->single()->create(['position' => 0]);
    $second = FramePage::factory()->for($frame)->create(['position' => 1]);

    $frame->assignVariant($second, FrameVariant::Single);

    expect($first->fresh()->variant)->toBeNull()
        ->and($second->fresh()->variant)->toBe(FrameVariant::Single);
});

it('ignores a page when given no variant', function () {
    $frame = Frame::factory()->withPages()->create();
    $page = $frame->pages->first();

    $frame->assignVariant($page, null);

    expect($page->fresh()->variant)->toBeNull();
});

it('keeps things as they are when a page gets the variant it already has', function () {
    $frame = Frame::factory()->withPages()->create();
    $page = $frame->pages->first();

    $frame->assignVariant($page, FrameVariant::Single);

    expect($page->fresh()->variant)->toBe(FrameVariant::Single);
});

it('refuses a page from another frame and changes nothing', function () {
    $frame = Frame::factory()->withPages()->create();
    $foreign = Frame::factory()->withPages()->create()->pages->first();

    expect(fn () => $frame->assignVariant($foreign, FrameVariant::Quad))
        ->toThrow(InvalidArgumentException::class)
        ->and($foreign->fresh()->variant)->toBe(FrameVariant::Single);
});

it('hides from clients a published frame left without a mapped page', function () {
    $frame = Frame::factory()->withPages()->published()->create();

    $frame->pages->each(fn (FramePage $page) => $frame->assignVariant($page, null));

    expect(Frame::visibleToClients()->count())->toBe(0);
});

it('writes the variant even when the page model is stale', function () {
    $frame = Frame::factory()->create();
    [$first, $second] = FramePage::factory()->for($frame)->count(2)->sequence(['position' => 0], ['position' => 1])->create();

    $frame->assignVariant($first, FrameVariant::Single);
    $frame->assignVariant($second, FrameVariant::Single);
    $frame->assignVariant($first, FrameVariant::Single);

    expect($first->fresh()->variant)->toBe(FrameVariant::Single)
        ->and($second->fresh()->variant)->toBeNull();
});
