<?php

use App\Models\Frame;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| These tests roll the migration back and play it again. MySQL commits at
| each schema change, so the test transaction cannot undo what they do: the
| next test starts from a database migrated afresh.
*/

beforeEach(function () {
    $this->migration = 'database/migrations/2026_12_05_175051_move_frame_colors_and_themes_to_pivot.php';
});

afterEach(function () {
    RefreshDatabaseState::$migrated = false;
});

it('keeps the first colour and theme of each frame when rolled back, then moves them again', function () {
    $several = Frame::factory()->withCategories('Wedding')->withColors('Neon', 'Sage green')->withThemes('Minimalist', 'Boho & nature')->create();
    $none = Frame::factory()->unclassified()->create();
    $ids = DB::table('frame_options')->pluck('id', 'label');

    $this->artisan('migrate:rollback', ['--path' => $this->migration])->assertSuccessful();

    $old = DB::table('frames')->get()->keyBy('id');

    // Sage green and Boho & nature come first in their lists.
    expect($old[$several->id]->color_id)->toBe($ids['Sage green'])
        ->and($old[$several->id]->theme_id)->toBe($ids['Boho & nature'])
        ->and($old[$none->id]->color_id)->toBeNull()
        ->and($old[$none->id]->theme_id)->toBeNull()
        ->and(DB::table('frame_category')->where('frame_id', $several->id)->pluck('frame_option_id')->all())->toBe([$ids['Wedding']])
        ->and(Schema::hasTable('frame_frame_option'))->toBeFalse();

    $this->artisan('migrate', ['--path' => $this->migration])->assertSuccessful();

    $several = Frame::find($several->id);

    expect($several->categories->pluck('label')->all())->toBe(['Wedding'])
        ->and($several->colors->pluck('label')->all())->toBe(['Sage green'])
        ->and($several->themes->pluck('label')->all())->toBe(['Boho & nature'])
        ->and(Frame::find($none->id)->colors)->toBeEmpty()
        ->and(Schema::hasColumns('frames', ['color_id']))->toBeFalse();
});
