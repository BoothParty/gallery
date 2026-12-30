<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A party's name is its subdomain, which browsers send in lowercase. PostgreSQL
 * only compares names whatever their case and accents with this collation,
 * which the lookups and the unique index then follow.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("create collation if not exists case_accent_insensitive (provider = icu, locale = 'und-u-ks-level1', deterministic = false)");

        Schema::table('parties', function (Blueprint $table): void {
            $table->string('name')->collation('case_accent_insensitive')->change();
        });
    }

    public function down(): void
    {
        Schema::table('parties', function (Blueprint $table): void {
            $table->string('name')->collation('default')->change();
        });

        DB::statement('drop collation if exists case_accent_insensitive');
    }
};
