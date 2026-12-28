<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Results for all centres, seen from HQ: sums over many centres, and what a centre still needs. No patient and no value stands here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_weeks', function (Blueprint $table): void {
            $table->date('week')->comment('The Monday. Results that were shown in this week');
            $table->string('text_key', 40)->comment('all, other, or our words about a test');
            $table->string('mark', 16)->default('')->comment('Which words the patients read');
            $table->unsignedInteger('centres');
            $table->unsignedInteger('shown');
            $table->unsignedInteger('opened');
            $table->unsignedInteger('asked');
            $table->jsonb('waits')->default('[]')->comment('Questions by how long they waited');
            $table->timestampTz('counted_at');
            $table->primary(['week', 'text_key', 'mark']);
        });

        Schema::create('result_looks', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->jsonb('numbers')->comment('For each number: centres, cases, and how many were not good');
            $table->timestampTz('counted_at');
        });

        Schema::create('result_needs', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres')->restrictOnDelete();
            $table->jsonb('needs')->comment('What this centre does not have yet. Nothing about a patient');
            $table->timestampTz('counted_at');
        });

        Schema::create('result_limits', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 10);
            $table->unsignedSmallInteger('value')->nullable()->comment('Of 100. Null: taken out');
            $table->string('source', 200);
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
        });

        DB::statement('grant select, insert, update, delete on result_weeks, result_looks, result_needs to bwm_app');
        DB::statement('grant select, insert on result_limits to bwm_app');
        DB::statement('revoke update, delete, truncate on result_limits from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['result_limits', 'result_needs', 'result_looks', 'result_weeks']);
    }
};
