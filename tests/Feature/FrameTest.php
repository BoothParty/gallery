<?php

use App\Enums\FrameLayer;
use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use App\Enums\FrameVariant;
use App\Exceptions\FrameNotPublishable;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Models\FramePage;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A frame with blank pages at positions 0 to $count - 1, none in a slot.
 *
 * @return array{Frame, list<FramePage>}
 */
function frameWithBlankPages(int $count): array
{
    $frame = Frame::factory()->create();
    $pages = collect(range(0, $count - 1))
        ->map(fn (int $position) => FramePage::factory()->for($frame)->create(['position' => $position]))
        ->all();

    return [$frame, $pages];
}

it('gets a public uuid, starts pending and has no categories by default', function () {
    $frame = Frame::create(Arr::except(Frame::factory()->raw(), ['status']));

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

it('deletes pages with their frame, slots filled or not', function () {
    $frame = Frame::factory()->withPages()->create();

    expect($frame->pages)->toHaveCount(2);

    $frame->delete();

    expect(FramePage::count())->toBe(0);
});

it('deletes the images of its pages with a frame deleted through its model', function () {
    Storage::fake('s3');
    $frame = Frame::factory()->create();
    FramePage::factory()->for($frame)->create(['position' => 0, 'image_path' => 'frames/0.png', 'transparent_image_path' => 'frames/0t.png']);
    FramePage::factory()->for($frame)->create(['position' => 1]);
    Storage::disk('s3')->put('frames/0.png', 'png');
    Storage::disk('s3')->put('frames/0t.png', 'png');

    $frame->delete();

    expect(FramePage::count())->toBe(0);
    Storage::disk('s3')->assertMissing(['frames/0.png', 'frames/0t.png']);
});

it('deletes the images and thumbnails of a page deleted through its model', function () {
    Storage::fake('s3');
    $page = FramePage::factory()->downloaded('frames/0')->create();
    $paths = ['frames/0.png', 'frames/0-transparent.png', 'frames/0-thumb.webp', 'frames/0-transparent-thumb.webp'];
    foreach ([...$paths, 'frames/other.png'] as $path) {
        Storage::disk('s3')->put($path, 'image');
    }

    $page->delete();

    Storage::disk('s3')->assertMissing($paths);
    Storage::disk('s3')->assertExists('frames/other.png');
});

it('has no image URL until the sync has downloaded the page', function () {
    $page = FramePage::factory()->create();

    expect($page->thumbnailUrl())->toBeNull()
        ->and($page->transparentThumbnailUrl())->toBeNull();
});

it('falls back on the full image for a page downloaded before thumbnails', function () {
    $page = FramePage::factory()->create(['image_path' => 'frames/0.png', 'transparent_image_path' => 'frames/0t.png']);

    expect($page->thumbnailUrl())->toContain('frames/0.png')
        ->and($page->transparentThumbnailUrl())->toContain('frames/0t.png');

    $page->update(['thumbnail_path' => 'frames/0-thumb.webp', 'transparent_thumbnail_path' => 'frames/0t-thumb.webp']);

    expect($page->thumbnailUrl())->toContain('frames/0-thumb.webp')
        ->and($page->transparentThumbnailUrl())->toContain('frames/0t-thumb.webp');
});

it('adds and removes an option only once, leaving the other lists alone', function () {
    [$wedding, $party, $blue] = [frameOptionId('Wedding'), frameOptionId('Party'), frameOptionId('Blue')];
    $frame = Frame::factory()->withCategories('Wedding')->withColors('Blue')->create();

    $frame->addOption(FrameOptionKind::Category, $wedding);
    $frame->addOption(FrameOptionKind::Category, $party);
    expect($frame->fresh()->categories->modelKeys())->toBe([$wedding, $party]);

    $frame->removeOption(FrameOptionKind::Category, $wedding);
    $frame->removeOption(FrameOptionKind::Category, $wedding);
    expect($frame->fresh()->categories->modelKeys())->toBe([$party])
        ->and($frame->fresh()->colors->modelKeys())->toBe([$blue]);
});

it('keeps the date a frame was first hidden', function () {
    $frame = Frame::factory()->create(['hidden_at' => now()->subDay()->startOfSecond()]);
    $hiddenAt = $frame->hidden_at;

    $frame->hide();

    expect($frame->fresh()->hidden_at->equalTo($hiddenAt))->toBeTrue();
});

it('lists its categories in the order of the options', function () {
    $frame = Frame::factory()->withCategories('Party', 'Wedding')->create();

    expect($frame->categories->pluck('label')->all())->toBe(['Wedding', 'Party']);

    FrameOption::find(frameOptionId('Wedding'))->update(['position' => 99]);

    expect($frame->fresh()->categories->pluck('label')->all())->toBe(['Party', 'Wedding']);
});

it('lists the options of a kind in their order', function () {
    FrameOption::factory()->theme()->create(['label' => 'Rock', 'position' => 10]);
    FrameOption::find(frameOptionId('Boho & nature'))->update(['position' => 20]);

    expect(FrameOption::ofKind(FrameOptionKind::Theme)->pluck('label')->all())
        ->toBe(['Elegant & classic', 'Festive & colourful', 'Minimalist', 'Night & glitter', 'Rock', 'Boho & nature'])
        ->and(FrameOption::ofKind(FrameOptionKind::Color)->first()->kind)->toBe(FrameOptionKind::Color);
});

it('makes options of each kind, a hex for colours only', function () {
    expect(FrameOption::factory()->color()->create()->hex)->toMatch('/^#[0-9a-f]{6}$/')
        ->and(FrameOption::factory()->category()->create())->kind->toBe(FrameOptionKind::Category)->hex->toBeNull()
        ->and(FrameOption::factory()->theme()->create())->kind->toBe(FrameOptionKind::Theme)->hex->toBeNull();
});

it('gives a new frame one default category, colour and theme, and takes them all away when unclassified', function () {
    $frame = Frame::factory()->create();
    $unclassified = Frame::factory()->unclassified()->create();

    expect($frame->categories)->toHaveCount(1)
        ->and($frame->categories->first()->kind)->toBe(FrameOptionKind::Category)
        ->and($frame->colors)->toHaveCount(1)
        ->and($frame->colors->first()->kind)->toBe(FrameOptionKind::Color)
        ->and($frame->themes)->toHaveCount(1)
        ->and($frame->themes->first()->kind)->toBe(FrameOptionKind::Theme)
        ->and($unclassified->categories)->toBeEmpty()
        ->and($unclassified->colors)->toBeEmpty()
        ->and($unclassified->themes)->toBeEmpty()
        ->and(FrameOption::count())->toBe(21);
});

it('gives a frame options outside the defaults, with a grey swatch for a colour', function () {
    $frame = Frame::factory()->withColors('Lilac')->withThemes('Rock')->withCategories('Garden party')->create();

    expect($frame->colors->sole()->hex)->toBe('#999999')
        ->and($frame->themes->sole()->hex)->toBeNull()
        ->and($frame->themes->sole()->kind)->toBe(FrameOptionKind::Theme)
        ->and($frame->categories->pluck('label')->all())->toBe(['Garden party'])
        ->and(Frame::factory()->withColors('Lilac')->create()->colors->modelKeys())->toBe($frame->colors->modelKeys());
});

it('loses an option deleted from the list', function () {
    $frame = Frame::factory()->withCategories('Wedding', 'Party')->withColors('Blue')->create();

    FrameOption::find(frameOptionId('Blue'))->delete();
    FrameOption::find(frameOptionId('Party'))->delete();

    $frame->refresh();
    expect($frame->colors)->toBeEmpty()
        ->and($frame->categories->pluck('label')->all())->toBe(['Wedding']);
});

it('publishes a frame with a category and a background', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->publish();

    expect($frame->fresh()->status)->toBe(FrameStatus::Published)
        ->and($frame->fresh()->published_at)->not->toBeNull();
});

it('refuses to publish without a category', function () {
    Frame::factory()->withPages()->withCategories()->create()->publish();
})->throws(FrameNotPublishable::class);

it('refuses to publish with only an overlay', function () {
    [$frame, [$page]] = frameWithBlankPages(1);
    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $page);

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

it('lists the variants without a background', function () {
    [$frame, [$page]] = frameWithBlankPages(1);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page);

    expect($frame->fresh()->missingVariants())->toBe([FrameVariant::Quad])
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

it('puts a page in a slot and moves it from the page that had it', function () {
    [$frame, [$first, $second]] = frameWithBlankPages(2);

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $first);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $second);

    expect($frame->fresh()->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($second->id);
});

it('lets one page be the background of both variants', function () {
    [$frame, [$page]] = frameWithBlankPages(1);

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $page);

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBe($page->id)
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($page->id)
        ->and($frame->missingVariants())->toBe([]);
});

it('empties a slot with null, leaving the other variant alone', function () {
    [$frame, [$page]] = frameWithBlankPages(1);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $page);

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, null);

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBe($page->id);
});

it('takes a page out of the other layer when it changes layer', function () {
    [$frame, [$page]] = frameWithBlankPages(1);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, $page);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, $page);

    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $page);

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Background, FrameVariant::Single))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull()
        ->and($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Quad))->toBe($page->id);
});

it('allows an overlay on a variant without background', function () {
    [$frame, [$page]] = frameWithBlankPages(1);

    $frame->assignPage(FrameLayer::Overlay, FrameVariant::Single, $page);

    $frame->refresh();
    expect($frame->pageIdFor(FrameLayer::Overlay, FrameVariant::Single))->toBe($page->id)
        ->and($frame->missingVariants())->toBe([FrameVariant::Single, FrameVariant::Quad]);
});

it('empties the slots of a deleted page', function () {
    $frame = Frame::factory()->withPages()->create();

    $frame->pages()->where('position', 1)->delete();

    expect($frame->fresh()->pageIdFor(FrameLayer::Background, FrameVariant::Quad))->toBeNull();
});

it('refuses a page from another frame and changes nothing', function () {
    $frame = Frame::factory()->withPages()->create();
    $foreign = Frame::factory()->withPages()->create()->pages->first();

    expect(fn () => $frame->assignPage(FrameLayer::Overlay, FrameVariant::Quad, $foreign))
        ->toThrow(InvalidArgumentException::class)
        ->and($frame->fresh()->pageIdFor(FrameLayer::Overlay, FrameVariant::Quad))->toBeNull();
});

it('hides from clients a published frame left without a background', function () {
    $frame = Frame::factory()->withPages()->published()->create();

    $frame->assignPage(FrameLayer::Background, FrameVariant::Single, null);
    $frame->assignPage(FrameLayer::Background, FrameVariant::Quad, null);

    expect(Frame::visibleToClients()->count())->toBe(0);
});

it('needs a colour and a theme to be published', function () {
    $frame = Frame::factory()->withPages()->unclassified()->withCategories('Wedding')->create();

    expect($frame->canBePublished())->toBeFalse()
        ->and(fn () => $frame->publish())->toThrow(FrameNotPublishable::class, 'needs a category, a colour, a theme and a background page before it is published.');

    $frame->addOption(FrameOptionKind::Color, frameOptionId('Dusty pink'));
    expect($frame->canBePublished())->toBeFalse();

    $frame->addOption(FrameOptionKind::Theme, frameOptionId('Minimalist'));
    expect($frame->canBePublished())->toBeTrue();
});

it('keeps the last colour and theme of a published frame', function () {
    $frame = Frame::factory()->withPages()->published()->withColors('Dusty pink')->withThemes('Minimalist')->create();

    expect(fn () => DB::transaction(fn () => $frame->applyChange(['remove_color' => frameOptionId('Dusty pink')])))->toThrow(FrameNotPublishable::class, 'needs a category, a colour, a theme and a background page to stay in the library.')
        ->and($frame->fresh()->colors->pluck('label')->all())->toBe(['Dusty pink']);
});
