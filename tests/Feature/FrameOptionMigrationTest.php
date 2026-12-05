<?php

use App\Models\Frame;
use App\Models\FrameOption;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| These tests roll the migration back and play it again, with the one moving
| colours and themes to the pivot that came after it. MySQL commits at each
| schema change, so the test transaction cannot undo what they do: the next
| test starts from a database migrated afresh.
*/

beforeEach(function () {
    $this->migration = [
        'database/migrations/2026_12_03_141947_create_frame_options_table.php',
        'database/migrations/2026_12_05_175051_move_frame_colors_and_themes_to_pivot.php',
    ];

    expect(Schema::hasTable('frames'))->toBeTrue();
});

afterEach(function () {
    RefreshDatabaseState::$migrated = false;
});

it('moves the categories, colour and theme of existing frames into options', function () {
    $this->artisan('migrate:rollback', ['--path' => $this->migration])->assertSuccessful();
    DB::table('frames')->insert([
        'uuid' => (string) Str::uuid(),
        'name' => 'Eucalyptus',
        'status' => 'published',
        'orientation' => 'portrait',
        'width' => 1200,
        'height' => 1800,
        'categories' => '["wedding","party"]',
        'color' => 'sauge',
        'theme' => 'boheme',
        'canva_design_id' => 'DAGmigration',
        'canva_title' => 'Eucalyptus',
        'canva_edit_url' => 'https://www.canva.com/design/DAGmigration/edit',
    ]);

    $this->artisan('migrate', ['--path' => $this->migration])->assertSuccessful();

    $column = fn (string $kind, string $column) => DB::table('frame_options')->where('kind', $kind)->orderBy('position')->pluck($column)->all();
    $frame = Frame::firstWhere('canva_design_id', 'DAGmigration');

    expect(FrameOption::count())->toBe(21)
        ->and($column('category', 'label'))->toBe(['Wedding', 'Birthday', 'Baptism', 'Corporate', 'Party', 'Holidays'])
        ->and($column('category', 'hex'))->toBe(array_fill(0, 6, null))
        ->and($column('category', 'position'))->toBe(range(0, 5))
        ->and($column('color', 'label'))->toBe(['Cream & gold', 'Sage green', 'Dusty pink', 'Terracotta', 'Blue', 'Black & white', 'Night & gold', 'Fir green', 'Pop yellow', 'Neon'])
        ->and($column('color', 'hex'))->toBe(['#d9c49e', '#8a9b7a', '#e2b4ab', '#c0643c', '#7f9fc0', '#171512', '#2b3142', '#24453a', '#f2c94c', '#e66bb4'])
        ->and($column('color', 'position'))->toBe(range(0, 9))
        ->and($column('theme', 'label'))->toBe(['Boho & nature', 'Elegant & classic', 'Festive & colourful', 'Minimalist', 'Night & glitter'])
        ->and($column('theme', 'hex'))->toBe(array_fill(0, 5, null))
        ->and($column('theme', 'position'))->toBe(range(0, 4))
        ->and($frame->colors->pluck('label')->all())->toBe(['Sage green'])
        ->and($frame->themes->pluck('label')->all())->toBe(['Boho & nature'])
        ->and($frame->categories->pluck('label')->all())->toBe(['Wedding', 'Party'])
        ->and(array_filter(['categories', 'color', 'theme'], fn (string $column) => Schema::hasColumn('frames', $column)))->toBe([]);
});

it('skips the category entries that are not text', function () {
    $this->artisan('migrate:rollback', ['--path' => $this->migration])->assertSuccessful();
    DB::table('frames')->insert([
        'uuid' => (string) Str::uuid(),
        'name' => 'Odd',
        'status' => 'pending',
        'orientation' => 'portrait',
        'width' => 1200,
        'height' => 1800,
        'categories' => '["wedding",null,5,["party"],{"label":"party"}]',
        'canva_design_id' => 'DAGodd',
        'canva_title' => 'Odd',
        'canva_edit_url' => 'https://www.canva.com/design/DAGodd/edit',
    ]);

    $this->artisan('migrate', ['--path' => $this->migration])->assertSuccessful();

    expect(Frame::firstWhere('canva_design_id', 'DAGodd')->categories->pluck('label')->all())->toBe(['Wedding']);
});

it('gives the frames their old values back when rolled back, then moves them again', function () {
    $classified = Frame::factory()->withCategories('Party', 'Wedding')->withColors('Sage green')->withThemes('Boho & nature')->create();
    $custom = Frame::factory()->withCategories('Garden party')->withColors('Lilac')->withThemes('Rock')->create();

    $this->artisan('migrate:rollback', ['--path' => $this->migration])->assertSuccessful();

    $old = DB::table('frames')->get()->keyBy('id');

    expect(json_decode($old[$classified->id]->categories))->toBe(['wedding', 'party'])
        ->and($old[$classified->id]->color)->toBe('sauge')
        ->and($old[$classified->id]->theme)->toBe('boheme')
        ->and(json_decode($old[$custom->id]->categories))->toBe([])
        ->and($old[$custom->id]->color)->toBeNull()
        ->and($old[$custom->id]->theme)->toBeNull()
        ->and(Schema::hasTable('frame_options'))->toBeFalse()
        ->and(Schema::hasTable('frame_category'))->toBeFalse()
        ->and(Schema::hasColumn('frames', 'color_id'))->toBeFalse();

    $this->artisan('migrate', ['--path' => $this->migration])->assertSuccessful();

    $classified = Frame::find($classified->id);
    $custom = Frame::find($custom->id);

    expect(FrameOption::count())->toBe(21)
        ->and($classified->categories->pluck('label')->all())->toBe(['Wedding', 'Party'])
        ->and($classified->colors->pluck('label')->all())->toBe(['Sage green'])
        ->and($classified->themes->pluck('label')->all())->toBe(['Boho & nature'])
        ->and($custom->categories)->toBeEmpty()
        ->and($custom->colors)->toBeEmpty()
        ->and($custom->themes)->toBeEmpty();
});
