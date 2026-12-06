<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each page also gets its export without background, laid over the
 * background when the page serves as an overlay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frame_pages', function (Blueprint $table) {
            $table->string('transparent_image_path')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('frame_pages', function (Blueprint $table) {
            $table->dropColumn('transparent_image_path');
        });
    }
};
