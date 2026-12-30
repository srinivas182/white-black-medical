<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The code for each thing on the price list of a stay. The hospital types it: we deliver no codes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('item_id');
            $table->string('code', 20)->default('');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'item_id']);
            $table->foreign(['centre_id', 'item_id'])->references(['centre_id', 'id'])->on('stay_items')->restrictOnDelete();
        });
        (new CentreSeparation(DB::connection()))->protect('stay_codes');
        // Papers of a stay have longer names. Wider only, so the program before this one still works.
        DB::statement('alter table claim_papers alter column kind type varchar(10)');
        DB::statement('alter table claim_looks alter column what type varchar(10)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_codes');
    }
};
