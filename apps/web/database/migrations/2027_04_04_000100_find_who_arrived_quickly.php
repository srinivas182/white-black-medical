<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The waiting list asks "who arrived today" all day long. Found by the load test: without this it read every visit of the centre. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('create index visits_centre_id_arrived_at_index on visits (centre_id, arrived_at) where arrived_at is not null');
    }

    public function down(): void
    {
        DB::statement('drop index visits_centre_id_arrived_at_index');
    }
};
