<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frame_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('frame_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('image_path')->nullable();
            $table->string('transparent_image_path')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('transparent_thumbnail_path')->nullable();
            $table->timestamps();

            $table->unique(['frame_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_pages');
    }
};
