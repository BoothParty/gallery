<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The frame as clients see it, one WebP per variant and size: background,
 * sample photo and overlay merged by `ComposeFramePreviews`.
 */
return new class extends Migration
{
    private const array COLUMNS = ['x1_thumbnail_path', 'x1_preview_path', 'x4_thumbnail_path', 'x4_preview_path'];

    public function up(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
