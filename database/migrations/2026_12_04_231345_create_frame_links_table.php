<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('frame_links', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('token', 64)->unique();
            $table->string('client_name');
            $table->string('client_email');
            $table->string('orientation');
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('last_visited_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('frame_links');
    }
};
