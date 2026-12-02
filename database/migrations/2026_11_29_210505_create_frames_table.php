<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frames', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('name');
            $table->string('status')->default('pending');
            $table->timestamp('hidden_at')->nullable();
            $table->string('orientation');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('categories');
            $table->string('canva_design_id')->unique();
            $table->string('canva_title');
            $table->text('canva_edit_url');
            $table->timestamp('canva_updated_at')->nullable();
            $table->timestamp('canva_synced_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frames');
    }
};
