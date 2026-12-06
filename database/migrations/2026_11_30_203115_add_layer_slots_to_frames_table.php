<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A page no longer carries a variant: the frame points at the background and
 * overlay page of each variant, so one page can serve both variants.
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

        Schema::table('frame_pages', function (Blueprint $table) {
            $table->dropUnique(['frame_id', 'variant']);
            $table->dropColumn('variant');
        });
    }

    public function down(): void
    {
        Schema::table('frame_pages', function (Blueprint $table) {
            $table->string('variant')->nullable()->after('image_path');
            $table->unique(['frame_id', 'variant']);
        });

        Schema::table('frames', function (Blueprint $table) {
            foreach (self::SLOTS as $column) {
                $table->dropConstrainedForeignId($column);
            }
        });
    }
};
