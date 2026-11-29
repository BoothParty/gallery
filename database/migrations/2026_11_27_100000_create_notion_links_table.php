<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notion_links', function (Blueprint $table) {
            $table->id();
            $table->morphs('notionable');
            $table->string('page_id')->index();
            $table->string('title');
            $table->text('url');
            $table->timestamps();

            $table->unique(['notionable_type', 'notionable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notion_links');
    }
};
