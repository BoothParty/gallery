<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The move from MySQL to PostgreSQL, run once per environment on a database
 * already migrated. Nothing is kept unless every row was copied and every
 * foreign key holds.
 */
class ImportMysqlDatabase extends Command
{
    /** Tables left alone: the target has its own migrations, and the cache rebuilds itself. */
    private const array SKIPPED = ['migrations', 'cache', 'cache_locks'];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:import-mysql
                            {--force : Overwrite a database that already has users or parties}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Replace the content of the PostgreSQL database with the one of the former MySQL database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('force') && (DB::table('users')->exists() || DB::table('parties')->exists())) {
            $this->components->error('The database already has users or parties. Use --force to overwrite it.');

            return self::FAILURE;
        }

        $source = DB::connection('mysql_source');
        $tables = array_values(array_diff(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            self::SKIPPED,
        ));

        foreach ($tables as $table) {
            $columns = Schema::getColumnListing($table);
            $sourceColumns = $source->getSchemaBuilder()->getColumnListing($table);

            if (array_diff($columns, $sourceColumns) !== [] || array_diff($sourceColumns, $columns) !== []) {
                $this->components->error("The table {$table} differs between the two databases. Run the migrations on both first.");

                return self::FAILURE;
            }
        }

        // The transaction on the source reads every table as of the same moment.
        $source->transaction(fn () => DB::transaction(function () use ($source, $tables): void {
            $foreignKeys = $this->dropForeignKeys();

            DB::statement('truncate table '.collect($tables)->map(fn (string $table) => DB::getQueryGrammar()->wrapTable($table))->implode(', '));

            foreach ($tables as $table) {
                $this->components->twoColumnDetail($table, (string) $this->copy($source, $table));
            }

            $foreignKeys->each(fn (object $key) => DB::statement("alter table {$key->table} add constraint {$key->name} {$key->definition}"));
        }));

        $this->components->info('The MySQL database was imported.');

        return self::SUCCESS;
    }

    /**
     * Drop the foreign keys, since frames, their pages and their options
     * point at each other: no order of the tables would satisfy them.
     *
     * @return Collection<int, object{table: string, name: string, definition: string}>
     */
    private function dropForeignKeys(): Collection
    {
        return collect(DB::select(<<<'SQL'
            select conrelid::regclass as "table", quote_ident(conname) as name, pg_get_constraintdef(oid) as definition
            from pg_constraint
            where contype = 'f' and connamespace = current_schema()::regnamespace
            SQL))
            ->each(fn (object $key) => DB::statement("alter table {$key->table} drop constraint {$key->name}"));
    }

    /**
     * Copy a table, and have its ids continue after the last one copied.
     *
     * @return int The number of rows copied.
     */
    private function copy(Connection $source, string $table): int
    {
        $columns = collect(Schema::getColumns($table));
        $rows = $source->table($table);

        ($columns->contains('name', 'id') ? $rows->clone()->lazyById(500) : $rows->clone()->cursor())
            ->map(fn (object $row) => (array) $row)
            ->chunk(500)
            ->each(fn ($chunk) => DB::table($table)->insert($chunk->values()->all()));

        $copied = DB::table($table)->count();

        if ($copied !== $rows->count()) {
            throw new RuntimeException("The table {$table} was not fully copied.");
        }

        if ($copied > 0 && $columns->contains(fn (array $column) => $column['name'] === 'id' && $column['auto_increment'])) {
            DB::select("select setval(pg_get_serial_sequence(?, 'id'), ?)", [$table, DB::table($table)->max('id')]);
        }

        return $copied;
    }
}
