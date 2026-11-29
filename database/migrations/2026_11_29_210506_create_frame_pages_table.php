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
            $table->unsignedTinyInteger('photo_slots')->nullable();
            $table->string('image_path')->nullable();
            $table->string('variant')->nullable();
            $table->timestamps();

            $table->unique(['frame_id', 'position']);
            $table->unique(['frame_id', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_pages');
    }
};
