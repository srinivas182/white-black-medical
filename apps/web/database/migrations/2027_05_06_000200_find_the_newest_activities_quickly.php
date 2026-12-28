<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The newest lines of one centre. Without this the database went back through the lines of all centres:
 * up to 5 seconds in a cell of 1 000 centres, see docs/testing/load.md.
 */
return new class extends Migration
{
    /** Built beside the work, so nobody waits. That is not possible inside a transaction. */
    public $withinTransaction = false;

    public function up(): void
    {
        // Left over from a try that was stopped: it is there and does not work.
        DB::statement('drop index concurrently if exists activities_centre_id_id_index');
        DB::statement('create index concurrently activities_centre_id_id_index on activities (centre_id, id)');
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists activities_centre_id_id_index');
    }
};
