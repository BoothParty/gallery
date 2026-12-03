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

function saveColors(array $options): TestResponse
{
    return test()->put(route('admin.frame-options.update', FrameOptionKind::Color), ['options' => $options]);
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

    $published = Frame::factory()->withPages()->published()->create(['color_id' => $drop->id]);
    $pending = Frame::factory()->create(['color_id' => $drop->id]);
    $hidden = Frame::factory()->withPages()->published()->hidden()->create(['color_id' => $drop->id]);

    saveColors([['id' => $keep->id, 'label' => 'Keep', 'hex' => '#111111']])
        ->assertSessionHas('inertia.flash_data.frame_options_saved', ['kind' => 'color', 'requeued' => 2]);

    expect($published->fresh())->color_id->toBeNull()->status->toBe(FrameStatus::Pending)
        ->and($pending->fresh())->color_id->toBeNull()->status->toBe(FrameStatus::Pending)
        ->and($hidden->fresh())->status->toBe(FrameStatus::Pending)->hidden_at->not->toBeNull();
});

it('keeps published a frame that still has another category', function () {
    $keeper = Frame::factory()->withPages()->published()->withCategories('Wedding', 'Party')->create();
    $loser = Frame::factory()->withPages()->published()->withCategories('Party')->create();
    $categories = FrameOption::query()->ofKind(FrameOptionKind::Category)->where('label', '!=', 'Party')
        ->get()->map(fn (FrameOption $option) => ['id' => $option->id, 'label' => $option->label]);

    $this->put(route('admin.frame-options.update', FrameOptionKind::Category), ['options' => $categories->all()])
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

    $this->put(route('admin.frame-options.update', FrameOptionKind::Theme), ['options' => $themes->all()])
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
    'id of another kind' => [[['id' => 'OTHER', 'label' => 'A', 'hex' => '#111111']], 'options.0.id'],
    'unknown id' => [[['id' => 999999, 'label' => 'A', 'hex' => '#111111']], 'options.0.id'],
]);

it('refuses a hex for a theme', function () {
    $this->put(route('admin.frame-options.update', FrameOptionKind::Theme), ['options' => [['label' => 'A', 'hex' => '#111111']]])
        ->assertSessionHasErrors('options.0.hex');

    expect(FrameOption::where('label', 'A')->exists())->toBeFalse();
});

it('keeps guests out', function () {
    auth()->logout();

    saveColors([['label' => 'A', 'hex' => '#111111']])->assertRedirect(route('login'));
});
