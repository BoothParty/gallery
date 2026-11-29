<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The Notion page a party was imported from now lives in notion_links, the
     * same as for any other model; the source columns go away with it.
     */
    public function up(): void
    {
        DB::table('parties')
            ->where('source_key', 'notion')
            ->whereNotNull('source_event_id')
            ->orderBy('id')
            ->each(function (object $party): void {
                $pageId = Str::after($party->source_event_id, 'notion:');

                DB::table('notion_links')->insertOrIgnore([
                    'notionable_type' => 'App\Models\Party',
                    'notionable_id' => $party->id,
                    'page_id' => $pageId,
                    'title' => $party->display_name ?: $party->name,
                    'url' => 'https://www.notion.so/'.str_replace('-', '', $pageId),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('parties', function (Blueprint $table) {
            $table->dropIndex(['source_key', 'source_event_id']);
            $table->dropColumn(['source_key', 'source_event_id']);
        });
    }

    /**
     * The columns come back empty: the links stay in notion_links.
     */
    public function down(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->string('source_key')->nullable()->after('name');
            $table->string('source_event_id')->nullable()->after('source_key');

            $table->index(['source_key', 'source_event_id']);
        });
    }
};
