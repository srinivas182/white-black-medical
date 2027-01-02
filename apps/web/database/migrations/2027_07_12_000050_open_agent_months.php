<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** No number of months means: as long as the centre pays. */
return new class extends Migration
{
    public function up(): void
    {
        // The program before this one still works: it writes 1 to 120 months, and these stay allowed. Only 0 is new.
        DB::statement('alter table agent_plans drop constraint agent_plans_numbers');
        DB::statement("alter table agent_plans add constraint agent_plans_numbers check (jsonb_typeof(percents) = 'array' and jsonb_array_length(percents) <= 10 and months between 0 and 120)");
    }

    public function down(): void
    {
        DB::statement('alter table agent_plans drop constraint agent_plans_numbers');
        DB::statement("alter table agent_plans add constraint agent_plans_numbers check (jsonb_typeof(percents) = 'array' and jsonb_array_length(percents) <= 10 and months between 1 and 120) not valid");
    }
};
