<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The frames a client hearted on the page their link opens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frame_link_favorites', function (Blueprint $table) {
            $table->foreignId('frame_link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('frame_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['frame_link_id', 'frame_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_link_favorites');
    }
};
