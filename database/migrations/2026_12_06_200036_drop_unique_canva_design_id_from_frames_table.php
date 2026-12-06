<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several frames can share a Canva design, each showing other pages of it:
 * the design id stays indexed for the sync, no longer unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            $table->index('canva_design_id');
            $table->dropUnique(['canva_design_id']);
        });
    }

    /**
     * Fails while two frames share a design: duplicates go first.
     */
    public function down(): void
    {
        Schema::table('frames', function (Blueprint $table) {
            $table->unique('canva_design_id');
            $table->dropIndex(['canva_design_id']);
        });
    }
};
