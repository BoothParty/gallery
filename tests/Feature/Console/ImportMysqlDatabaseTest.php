<?php

use App\Models\Party;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The former database is played by a second schema of the test database: the
 * same tables, reached through a connection of its own.
 */
beforeEach(function () {
    config()->set('database.connections.mysql_source', [
        ...config('database.connections.pgsql'),
        'database' => DB::getDatabaseName(),
        'search_path' => 'mysql_source',
    ]);

    DB::purge('mysql_source');
    DB::connection('mysql_source')->statement('create schema mysql_source');
    Artisan::call('migrate', ['--database' => 'mysql_source', '--force' => true]);

    $this->source = DB::connection('mysql_source');
    $this->source->table('users')->insert(['id' => 7, 'name' => 'Alice', 'email' => 'alice@example.com']);
    $this->source->table('parties')->insert(['id' => 41, 'name' => 'Marie-et-Paul', 'host_token' => 'secret', 'user_id' => 7, 'created_at' => '2026-07-14 20:30:00']);
    $this->source->table('party_activities')->insert(['party_id' => 41, 'type' => 'pictures_downloaded', 'properties' => '{"count": 12}']);
});

afterEach(function () {
    DB::connection('mysql_source')->statement('drop schema mysql_source cascade');
    DB::purge('mysql_source');
});

it('copies the rows with their ids, dates and links', function () {
    $this->artisan('db:import-mysql')->assertSuccessful();

    $party = Party::query()->sole();

    expect($party->id)->toBe(41)
        ->and($party->user->email)->toBe('alice@example.com')
        ->and($party->created_at->toDateTimeString())->toBe('2026-07-14 20:30:00')
        ->and($party->activities()->sole()->properties)->toBe(['count' => 12]);
});

it('copies frames, pages and options that point at each other', function () {
    $this->source->table('frames')->insert(['id' => 3, 'uuid' => fake()->uuid(), 'name' => 'Or', 'status' => 'published', 'orientation' => 'portrait', 'width' => 10, 'height' => 15, 'canva_design_id' => 'D1', 'canva_title' => 'Or', 'canva_edit_url' => 'https://canva.test', 'canva_updated_at' => now()]);
    $this->source->table('frame_pages')->insert(['id' => 5, 'frame_id' => 3, 'position' => 1]);
    $this->source->table('frames')->update(['x1_background_page_id' => 5]);
    $this->source->table('frame_options')->where('kind', 'theme')->update(['sample_frame_id' => 3]);

    $this->artisan('db:import-mysql')->assertSuccessful();

    expect(DB::table('frames')->sole()->x1_background_page_id)->toBe(5)
        ->and(DB::table('frame_options')->where('sample_frame_id', 3)->count())->toBe($this->source->table('frame_options')->where('kind', 'theme')->count());
});

it('copies a table larger than a batch', function () {
    $this->source->table('pictures')->insert(array_map(
        fn (int $number) => ['party_id' => 41, 'path' => "pictures/{$number}.jpg"],
        range(1, 501),
    ));

    $this->artisan('db:import-mysql')->assertSuccessful();

    expect(DB::table('pictures')->distinct()->count('path'))->toBe(501);
});

it('gives new rows the ids after the imported ones', function () {
    $this->artisan('db:import-mysql')->assertSuccessful();

    expect(User::factory()->create()->id)->toBe(8);
});

it('keeps the foreign keys', function () {
    $foreignKeys = Schema::getForeignKeys('pictures');

    $this->artisan('db:import-mysql')->assertSuccessful();

    expect($foreignKeys)->not->toBeEmpty()
        ->and(Schema::getForeignKeys('pictures'))->toEqual($foreignKeys);
});

it('overwrites a database in use only when forced', function () {
    $existing = User::factory()->create();

    $this->artisan('db:import-mysql')->assertFailed();
    $this->assertModelExists($existing);

    $this->artisan('db:import-mysql', ['--force' => true])->assertSuccessful();
    expect(User::query()->sole()->email)->toBe('alice@example.com');
});

it('refuses a database whose tables differ', function () {
    $this->source->statement('alter table parties drop column description');

    $this->artisan('db:import-mysql')->expectsOutputToContain('parties')->assertFailed();

    expect(Party::query()->exists())->toBeFalse();
});
