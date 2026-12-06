<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the clients' questionnaire shows with the options: a line of help
 * under each event, a frame illustrating each theme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frame_options', function (Blueprint $table) {
            $table->string('help', 120)->nullable()->after('hex');
            $table->foreignId('sample_frame_id')->nullable()->after('help')->constrained('frames')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('frame_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sample_frame_id');
            $table->dropColumn('help');
        });
    }
};
