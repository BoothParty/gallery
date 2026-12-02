<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each image of a page also gets a small WebP thumbnail, which the admin
 * screen shows in place of the full export.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frame_pages', function (Blueprint $table) {
            $table->string('thumbnail_path')->nullable()->after('transparent_image_path');
            $table->string('transparent_thumbnail_path')->nullable()->after('thumbnail_path');
        });
    }

    public function down(): void
    {
        Schema::table('frame_pages', function (Blueprint $table) {
            $table->dropColumn(['thumbnail_path', 'transparent_thumbnail_path']);
        });
    }
};
