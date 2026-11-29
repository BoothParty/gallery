<?php

use App\Models\NotionLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * MySQL commits implicitly around every schema change, so the rows written
 * here escape the test transaction: they are wiped by hand afterwards.
 */
afterEach(function () {
    NotionLink::query()->delete();
    DB::table('parties')->delete();
});

function moveNotionSourcesMigration(): object
{
    return require database_path('migrations/2026_11_27_100100_move_notion_sources_to_notion_links.php');
}

/**
 * @param  array<string, string|null>  $attributes
 */
function partyWithSource(array $attributes): int
{
    return DB::table('parties')->insertGetId([
        'host_token' => Str::random(48),
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);
}

it('moves the notion source of the parties to notion links', function () {
    $migration = moveNotionSourcesMigration();
    $migration->down();

    $titled = partyWithSource(['name' => 'mariage-pinel', 'display_name' => 'Mariage Pinel', 'source_key' => 'notion', 'source_event_id' => 'notion:aaaa-bbbb']);
    $untitled = partyWithSource(['name' => 'soiree-teclib', 'source_key' => 'notion', 'source_event_id' => 'notion:cccc-dddd']);
    partyWithSource(['name' => 'stub-party', 'source_key' => 'stub', 'source_event_id' => 'stub:stub-soiree']);

    $migration->up();

    expect(NotionLink::query()->orderBy('notionable_id')->get()->map->only('notionable_type', 'notionable_id', 'page_id', 'title', 'url')->all())
        ->toBe([
            ['notionable_type' => 'App\Models\Party', 'notionable_id' => $titled, 'page_id' => 'aaaa-bbbb', 'title' => 'Mariage Pinel', 'url' => 'https://www.notion.so/aaaabbbb'],
            ['notionable_type' => 'App\Models\Party', 'notionable_id' => $untitled, 'page_id' => 'cccc-dddd', 'title' => 'soiree-teclib', 'url' => 'https://www.notion.so/ccccdddd'],
        ])
        ->and(Schema::hasColumn('parties', 'source_key'))->toBeFalse()
        ->and(Schema::hasColumn('parties', 'source_event_id'))->toBeFalse();
});
