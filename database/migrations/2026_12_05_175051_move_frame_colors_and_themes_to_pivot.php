<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A frame takes several colours and themes, as it takes several events: the
 * table of its categories becomes the table of all its options, and its
 * colour and theme move there. Rolled back, a frame keeps the first colour
 * and the first theme of their lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('frame_category', 'frame_frame_option');

        DB::table('frame_frame_option')->insertUsing(
            ['frame_id', 'frame_option_id'],
            DB::table('frames')->whereNotNull('color_id')->select('id', 'color_id')
                ->unionAll(DB::table('frames')->whereNotNull('theme_id')->select('id', 'theme_id')),
        );

        Schema::table('frames', function (Blueprint $table) {
            $table->dropConstrainedForeignId('color_id');
            $table->dropConstrainedForeignId('theme_id');
        });
    }

    public function down(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            $table->foreignId('color_id')->nullable()->after('height')->constrained('frame_options')->nullOnDelete();
            $table->foreignId('theme_id')->nullable()->after('color_id')->constrained('frame_options')->nullOnDelete();
        });

        $firsts = DB::table('frame_frame_option')
            ->join('frame_options', 'frame_options.id', '=', 'frame_frame_option.frame_option_id')
            ->whereIn('frame_options.kind', ['color', 'theme'])
            ->orderBy('frame_options.position')
            ->get(['frame_frame_option.frame_id', 'frame_options.id', 'frame_options.kind'])
            ->groupBy(['frame_id', 'kind']);

        foreach ($firsts as $frameId => $kinds) {
            DB::table('frames')->where('id', $frameId)->update([
                'color_id' => $kinds->get('color')?->first()->id,
                'theme_id' => $kinds->get('theme')?->first()->id,
            ]);
        }

        DB::table('frame_frame_option')
            ->whereIn('frame_option_id', DB::table('frame_options')->whereIn('kind', ['color', 'theme'])->select('id'))
            ->delete();

        Schema::rename('frame_frame_option', 'frame_category');
    }
};
