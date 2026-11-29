<?php

use App\Enums\FrameCategory;
use App\Enums\FrameStatus;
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
