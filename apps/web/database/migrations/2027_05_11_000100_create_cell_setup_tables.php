<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Setting up a cell, and what the cells may cost. Only HQ. Nothing about a centre or a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cell_setup_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 30);
            $table->boolean('try')->comment('Only tried out, with a database that was thrown away');
            $table->boolean('ok');
            $table->string('version', 60);
            $table->unsignedInteger('seconds');
            $table->jsonb('steps')->comment('Step, how it went, and words. Never a key or a password');
            $table->timestampTz('created_at', 6);
        });

        Schema::create('cell_marks', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 30);
            $table->string('step', 10);
            $table->boolean('done');
            $table->string('words', 200);
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['cell', 'step', 'id']);
        });

        Schema::create('cost_limits', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 30)->comment('Empty: all cells together');
            $table->unsignedBigInteger('cents')->nullable()->comment('For a month. Null: taken out');
            $table->string('source', 200);
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['cell', 'id']);
        });

        Schema::create('cost_charges', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 30)->comment('Empty: for all cells together');
            $table->date('month')->comment('The first day of the month that it is for');
            $table->bigInteger('cents')->comment('Below zero: takes an older line back');
            $table->string('source', 200);
            $table->string('by', 120);
            $table->foreignId('undoes_id')->nullable()->unique()->constrained('cost_charges');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at', 6);
            $table->index(['month', 'cell']);
        });

        DB::statement('grant select, insert on cell_setup_runs, cell_marks, cost_limits, cost_charges to bwm_app');
        DB::statement('revoke update, delete, truncate on cell_setup_runs, cell_marks, cost_limits, cost_charges from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['cost_charges', 'cost_limits', 'cell_marks', 'cell_setup_runs']);
    }
};
