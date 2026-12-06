<?php

use App\Enums\FrameOptionKind;
use App\Enums\FrameStatus;
use App\Models\Frame;
use App\Models\FrameOption;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    FrameOption::query()->where('kind', FrameOptionKind::Color)->delete();
});

/**
 * Save a list as the dialog does, from the list saved now unless another base is given.
 *
 * @param  list<int>|null  $base
 */
function saveOptions(FrameOptionKind $kind, mixed $options, ?array $base = null): TestResponse
{
    return test()->put(route('admin.frame-options.update', $kind), [
        'options' => $options,
        'base' => $base ?? FrameOption::query()->where('kind', $kind)->pluck('id')->all(),
    ]);
}

function saveColors(mixed $options, ?array $base = null): TestResponse
{
    return saveOptions(FrameOptionKind::Color, $options, $base);
}

function colorList(): array
{
    return FrameOption::query()->ofKind(FrameOptionKind::Color)->pluck('label')->all();
}

it('creates, renames and reorders the values of a kind', function () {
    $a = FrameOption::factory()->color()->create(['label' => 'A', 'hex' => '#111111', 'position' => 0]);
    $b = FrameOption::factory()->color()->create(['label' => 'B', 'hex' => '#222222', 'position' => 1]);

    saveColors([
        ['id' => $b->id, 'label' => 'B2', 'hex' => '#222222'],
        ['label' => 'New', 'hex' => '#123abc'],
        ['id' => $a->id, 'label' => 'A', 'hex' => '#111111'],
    ])->assertRedirect(route('admin.frames.index'))
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'color', 'requeued' => 0]);

    expect(colorList())->toBe(['B2', 'New', 'A'])
        ->and(FrameOption::where('label', 'New')->value('hex'))->toBe('#123abc')
        ->and($a->fresh()->position)->toBe(2)
        ->and($b->fresh()->label)->toBe('B2');
});

it('swaps two labels in one save', function () {
    $blue = FrameOption::factory()->color()->create(['label' => 'Blue', 'hex' => '#111111', 'position' => 0]);
    $neon = FrameOption::factory()->color()->create(['label' => 'Neon', 'hex' => '#222222', 'position' => 1]);

    saveColors([
        ['id' => $blue->id, 'label' => 'Neon', 'hex' => '#111111'],
        ['id' => $neon->id, 'label' => 'Blue', 'hex' => '#222222'],
    ])->assertSessionHasNoErrors();

    expect($blue->fresh()->label)->toBe('Neon')->and($neon->fresh()->label)->toBe('Blue');
});

it('sends back to review the published frames that lose their colour or theme', function () {
    $keep = FrameOption::factory()->color()->create(['label' => 'Keep', 'hex' => '#111111', 'position' => 0]);
    $drop = FrameOption::factory()->color()->create(['label' => 'Drop', 'hex' => '#222222', 'position' => 1]);

    $published = Frame::factory()->withPages()->published()->withColors('Drop')->create();
    $pending = Frame::factory()->withColors('Drop')->create();
    $hidden = Frame::factory()->withPages()->published()->hidden()->withColors('Drop')->create();
    $both = Frame::factory()->withPages()->published()->withColors('Drop', 'Keep')->create();

    saveColors([['id' => $keep->id, 'label' => 'Keep', 'hex' => '#111111']])
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'color', 'requeued' => 2]);

    expect($published->fresh())->colors->toBeEmpty()->status->toBe(FrameStatus::Pending)
        ->and($pending->fresh())->colors->toBeEmpty()->status->toBe(FrameStatus::Pending)
        ->and($hidden->fresh())->status->toBe(FrameStatus::Pending)->hidden_at->not->toBeNull()
        ->and($both->fresh())->colors->pluck('label')->all()->toBe(['Keep'])->status->toBe(FrameStatus::Published);
});

it('keeps published a frame that still has another category', function () {
    $keeper = Frame::factory()->withPages()->published()->withCategories('Wedding', 'Party')->create();
    $loser = Frame::factory()->withPages()->published()->withCategories('Party')->create();
    $categories = FrameOption::query()->ofKind(FrameOptionKind::Category)->where('label', '!=', 'Party')
        ->get()->map(fn (FrameOption $option) => ['id' => $option->id, 'label' => $option->label]);

    saveOptions(FrameOptionKind::Category, $categories->all())
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'category', 'requeued' => 1]);

    expect($keeper->fresh()->status)->toBe(FrameStatus::Published)
        ->and($loser->fresh()->status)->toBe(FrameStatus::Pending);
});

it('leaves alone published frames that did not carry the deleted value', function () {
    $theme = FrameOption::query()->ofKind(FrameOptionKind::Theme)->first();
    $frame = Frame::factory()->withPages()->unclassified()->create();
    $frame->update(['status' => FrameStatus::Published]);

    $themes = FrameOption::query()->ofKind(FrameOptionKind::Theme)->where('id', '!=', $theme->id)
        ->get()->map(fn (FrameOption $option) => ['id' => $option->id, 'label' => $option->label]);

    saveOptions(FrameOptionKind::Theme, $themes->all())
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'theme', 'requeued' => 0]);

    expect($frame->fresh()->status)->toBe(FrameStatus::Published);
});

it('validates the list', function (array $options, string $errorKey) {
    $other = FrameOption::factory()->theme()->create();
    FrameOption::factory()->color()->create(['label' => 'Existing', 'hex' => '#111111', 'position' => 0]);
    $options = json_decode(str_replace('OTHER', (string) $other->id, json_encode($options)), true);

    saveColors($options)->assertSessionHasErrors($errorKey);

    expect(colorList())->toBe(['Existing']);
})->with([
    'empty list' => [[], 'options'],
    'empty label' => [[['label' => '', 'hex' => '#111111']], 'options.0.label'],
    'label too long' => [[['label' => str_repeat('a', 61), 'hex' => '#111111']], 'options.0.label'],
    'duplicate labels' => [[['label' => 'blue', 'hex' => '#111111'], ['label' => 'Blue', 'hex' => '#222222']], 'options.1.label'],
    'missing hex' => [[['label' => 'A']], 'options.0.hex'],
    'bad hex' => [[['label' => 'A', 'hex' => '#12345g']], 'options.0.hex'],
    'uppercase hex' => [[['label' => 'A', 'hex' => '#ABCDEF']], 'options.0.hex'],
    'options keyed by name' => [['first' => ['label' => 'A', 'hex' => '#111111']], 'options'],
    'id of another kind' => [[['id' => 'OTHER', 'label' => 'A', 'hex' => '#111111']], 'options.0.id'],
    'unknown id' => [[['id' => 999999, 'label' => 'A', 'hex' => '#111111']], 'options.0.id'],
]);

it('keeps the line of help of an event and the frame illustrating a theme', function () {
    $wedding = FrameOption::query()->where('kind', FrameOptionKind::Category)->where('label', 'Wedding')->sole();
    $boho = FrameOption::query()->where('kind', FrameOptionKind::Theme)->where('label', 'Boho & nature')->sole();
    $sample = Frame::factory()->create();
    $keep = fn (FrameOptionKind $kind, array $changes) => FrameOption::query()->ofKind($kind)->get()
        ->map(fn (FrameOption $option) => ['id' => $option->id, 'label' => $option->label, ...($option->is($wedding) || $option->is($boho) ? $changes : [])])
        ->all();

    saveOptions(FrameOptionKind::Category, $keep(FrameOptionKind::Category, ['help' => '  Cérémonie, cocktail  ']))->assertSessionHasNoErrors();
    saveOptions(FrameOptionKind::Theme, $keep(FrameOptionKind::Theme, ['sample_frame' => $sample->uuid]))->assertSessionHasNoErrors();

    expect($wedding->fresh()->help)->toBe('Cérémonie, cocktail')
        ->and($boho->fresh()->sample_frame_id)->toBe($sample->id)
        ->and(collect(FrameOption::listOf(FrameOptionKind::Theme))->firstWhere('id', $boho->id)['sample_frame'])->toBe($sample->uuid);

    $sample->delete();

    expect($boho->fresh()->sample_frame_id)->toBeNull();
});

it('takes a line of help for events only, and a sample frame for themes only', function (FrameOptionKind $kind, array $option, string $errorKey) {
    saveOptions($kind, [$option])->assertSessionHasErrors($errorKey);
})->with([
    'help on a theme' => [FrameOptionKind::Theme, ['label' => 'A', 'help' => 'Aide'], 'options.0.help'],
    'sample on an event' => [FrameOptionKind::Category, ['label' => 'A', 'sample_frame' => 'x'], 'options.0.sample_frame'],
    'unknown sample' => [FrameOptionKind::Theme, ['label' => 'A', 'sample_frame' => 'unknown'], 'options.0.sample_frame'],
    'help too long' => [FrameOptionKind::Category, ['label' => 'A', 'help' => str_repeat('a', 121)], 'options.0.help'],
]);

it('refuses a hex for a theme', function () {
    saveOptions(FrameOptionKind::Theme, [['label' => 'A', 'hex' => '#111111']])
        ->assertSessionHasErrors('options.0.hex');

    expect(FrameOption::where('label', 'A')->exists())->toBeFalse();
});

it('refuses an id twice in the list', function () {
    $blue = FrameOption::factory()->color()->create(['label' => 'Blue', 'hex' => '#111111', 'position' => 0]);

    saveColors([
        ['id' => $blue->id, 'label' => 'Blue', 'hex' => '#111111'],
        ['id' => $blue->id, 'label' => 'Navy', 'hex' => '#222222'],
    ])->assertSessionHasErrors('options.1.id');

    expect(colorList())->toBe(['Blue']);
});

it('refuses a list changed since the dialog opened, and changes nothing', function () {
    $blue = FrameOption::factory()->color()->create(['label' => 'Blue', 'hex' => '#111111', 'position' => 0]);
    $base = [$blue->id];
    FrameOption::factory()->color()->create(['label' => 'Added meanwhile', 'hex' => '#222222', 'position' => 1]);

    saveColors([['id' => $blue->id, 'label' => 'Navy', 'hex' => '#111111']], $base)
        ->assertSessionHasErrors(['options' => 'This list changed meanwhile, reopen it.']);

    expect(colorList())->toBe(['Blue', 'Added meanwhile']);
});

it('saves a list whose base is the list saved now', function () {
    $blue = FrameOption::factory()->color()->create(['label' => 'Blue', 'hex' => '#111111', 'position' => 0]);
    $neon = FrameOption::factory()->color()->create(['label' => 'Neon', 'hex' => '#222222', 'position' => 1]);

    saveColors([['id' => $blue->id, 'label' => 'Navy', 'hex' => '#111111']], [$neon->id, $blue->id])
        ->assertSessionHasNoErrors();

    expect(colorList())->toBe(['Navy']);
});

it('asks for the list the dialog started from', function (mixed $base, string $errorKey) {
    FrameOption::factory()->color()->create(['label' => 'Blue', 'hex' => '#111111', 'position' => 0]);

    $this->put(route('admin.frame-options.update', FrameOptionKind::Color), array_filter([
        'options' => [['label' => 'A', 'hex' => '#111111']],
        'base' => $base,
    ], fn (mixed $value) => $value !== 'MISSING'))->assertSessionHasErrors($errorKey);

    expect(colorList())->toBe(['Blue']);
})->with([
    'missing' => ['MISSING', 'base'],
    'keyed by name' => [['first' => 1], 'base'],
    'not an id' => [['blue'], 'base.0'],
]);

it('sends back to review a published frame left without a background once it loses a category', function () {
    $frame = Frame::factory()->published()->withCategories('Wedding', 'Party')->create();
    $categories = FrameOption::query()->ofKind(FrameOptionKind::Category)->where('label', '!=', 'Party')
        ->get()->map(fn (FrameOption $option) => ['id' => $option->id, 'label' => $option->label]);

    saveOptions(FrameOptionKind::Category, $categories->all())
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'category', 'requeued' => 1]);

    expect($frame->fresh()->status)->toBe(FrameStatus::Pending);
});

it('saves all or nothing', function () {
    $keep = FrameOption::factory()->color()->create(['label' => 'Keep', 'hex' => '#111111', 'position' => 0]);
    $drop = FrameOption::factory()->color()->create(['label' => 'Drop', 'hex' => '#222222', 'position' => 1]);
    $frame = Frame::factory()->withPages()->published()->withColors('Drop')->create();
    $before = colorList();
    FrameOption::creating(fn () => throw new RuntimeException('The disk is full.'));

    saveColors([
        ['id' => $keep->id, 'label' => 'Kept', 'hex' => '#111111'],
        ['label' => 'New', 'hex' => '#333333'],
    ])->assertServerError();

    expect(colorList())->toBe($before)
        ->and($frame->fresh())->colors->modelKeys()->toBe([$drop->id])->status->toBe(FrameStatus::Published);
});

it('answers an unknown kind with a 404', function () {
    $this->put('/admin/frame-options/flavour', ['options' => [['label' => 'A']], 'base' => []])->assertNotFound();
});

it('keeps guests out', function () {
    auth()->logout();

    saveColors([['label' => 'A', 'hex' => '#111111']])->assertRedirect(route('login'));
});
