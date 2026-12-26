<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** For HQ: breaches with their steps, and practices. Lines are only added, never changed: it is proof. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_breaches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 1')->unique();
            $table->string('title', 160);
            $table->text('words')->comment('Locked');
            $table->string('whose', 10)->comment('centres, own or both');
            $table->timestampTz('found_at');
            $table->string('by', 160);
            $table->uuid('key')->unique()->comment('One press, one line');
            $table->timestampTz('created_at');
        });

        Schema::create('hq_breach_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('breach_id')->constrained('hq_breaches')->restrictOnDelete();
            $table->string('step', 20);
            $table->boolean('skipped')->default(false)->comment('Not needed, and why');
            $table->text('words')->comment('Locked');
            $table->string('by', 160);
            $table->timestampTz('created_at');
            $table->unique(['breach_id', 'step']);
        });

        Schema::create('hq_drills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->date('day');
            $table->boolean('ok');
            $table->unsignedInteger('minutes');
            $table->text('words')->comment('Locked');
            $table->string('by', 160);
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->index(['kind', 'day']);
        });

        foreach (['hq_breaches', 'hq_breach_steps', 'hq_drills'] as $table) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        Schema::table('hq_members', fn (Blueprint $table) => $table->timestampTz('ended_at')->nullable()->comment('May not come in any more. The line stays: it stands in the log'));
        Schema::table('backups', fn (Blueprint $table) => $table->jsonb('sums')->nullable()->comment('All amounts of money added up per table, to compare after a restore'));
    }

    public function down(): void
    {
        Schema::table('backups', fn (Blueprint $table) => $table->dropColumn('sums'));
        Schema::table('hq_members', fn (Blueprint $table) => $table->dropColumn('ended_at'));
        array_map(Schema::dropIfExists(...), ['hq_drills', 'hq_breach_steps', 'hq_breaches']);
    }
};
