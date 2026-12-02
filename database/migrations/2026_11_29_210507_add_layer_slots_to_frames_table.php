<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The frame points at the background and overlay page of each variant, so
 * one page can serve both variants. Apart from the frames table, since these
 * keys point at frame_pages, which itself points at frames.
 */
return new class extends Migration
{
    private const array SLOTS = ['x1_background_page_id', 'x4_background_page_id', 'x1_overlay_page_id', 'x4_overlay_page_id'];

    public function up(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            foreach (self::SLOTS as $column) {
                $table->foreignId($column)->nullable()->constrained('frame_pages')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            foreach (self::SLOTS as $column) {
                $table->dropConstrainedForeignId($column);
            }
        });
    }
};
