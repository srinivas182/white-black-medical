<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The questions of the anaesthetist, the recovery score of the hospital, and every step from the first look to leaving recovery. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sleep_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 5)->comment('look: the questions before. wake: the score of recovery');
            $table->jsonb('body');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index sleep_rules_one on sleep_rules (centre_id, kind) where signed_at is not null and off_at is null');
        DB::statement('alter table sleep_rules add constraint sleep_rule_two_people check (signed_by is null or signed_by <> made_by)');

        Schema::create('sleep_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('case_id');
            $table->uuid('key');
            $table->string('kind', 7)->comment('look, unseen, begin, given, note, undo, end, came, score, left, without, seen, signed or added');
            $table->unsignedInteger('version')->comment('Of the operation, when it was written');
            $table->text('body')->comment('Locked');
            $table->uuid('staff_id');
            $table->timestampTz('happened_at');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id', 'id']);
        });

        foreach (['sleep_rules', 'sleep_lines'] as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        DB::statement('grant update (signed_by, signed_at, off_by, off_at) on sleep_rules to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('sleep_lines');
        Schema::dropIfExists('sleep_rules');
    }
};
