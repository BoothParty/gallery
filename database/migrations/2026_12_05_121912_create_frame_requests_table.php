<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a client sent the studio from their frames page, and the frames it
 * is about, in the order they were listed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frame_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('frame_link_id')->constrained()->cascadeOnDelete();
            $table->string('mode');
            $table->text('comment')->nullable();
            $table->string('client_name');
            $table->string('client_email');
            $table->timestamps();
        });

        Schema::create('frame_request_frame', function (Blueprint $table) {
            $table->foreignId('frame_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('frame_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');

            $table->primary(['frame_request_id', 'frame_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frame_request_frame');
        Schema::dropIfExists('frame_requests');
    }
};
