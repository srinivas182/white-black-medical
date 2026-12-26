<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Care programmes of a centre, and lists that a patient gives to somebody who helps at home. */
return new class extends Migration
{
    public function up(): void
    {
        $separation = new CentreSeparation(DB::connection());

        Schema::create('care_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            // Which programme a person is in says something about health, so it is locked like a name.
            $table->text('kind')->comment('Locked');
            $table->text('base')->comment('Locked: the day from which it counts');
            $table->text('agreed')->comment('Locked: who said yes, and why it was not the patient');
            $table->string('version', 40)->comment('Of programmes.json');
            $table->boolean('remind')->comment('It is safe to write to the phone in the file');
            $table->boolean('in_app')->comment('It may stand in the app of the patient');
            $table->boolean('ready')->comment('No: somebody first has to copy the booklet');
            $table->string('state', 5)->default('on')->comment('on or ended');
            $table->text('ended')->nullable()->comment('Locked: why, and words');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('started_by');
            $table->timestampsTz();
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'state']);
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('care_plan_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->uuid('patient_id');
            $table->unsignedSmallInteger('position');
            $table->text('name')->comment('Locked: key of the step');
            $table->unsignedSmallInteger('every')->default(0)->comment('Months until the next one. 0: once');
            $table->date('from_on');
            $table->date('due_on');
            $table->date('late_on')->comment('The last day that is in time');
            $table->string('state', 5)->default('open')->comment('open, done, skip or gone');
            $table->date('done_on')->nullable();
            $table->uuid('done_by')->nullable();
            $table->text('result')->nullable()->comment('Locked: words, and what became of each vaccine');
            $table->uuid('treatment_id')->nullable();
            $table->unsignedSmallInteger('told')->default(0);
            $table->timestampTz('told_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('care_plans');
            $table->index(['centre_id', 'state', 'from_on']);
            $table->index(['centre_id', 'late_on']);
            $table->index(['centre_id', 'plan_id', 'position']);
        });

        Schema::create('care_plan_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->uuid('step_id')->nullable();
            $table->string('kind', 10);
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('care_plans');
            $table->index(['centre_id', 'plan_id', 'id']);
        });

        foreach (['care_plans', 'care_plan_steps', 'care_plan_lines'] as $table) {
            $separation->protect($table);
        }

        // Not of a centre. The patient gives it, and takes it back.
        Schema::create('home_helps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained();
            $table->foreignUuid('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('phone_index', 64)->index()->comment('Of who helps');
            $table->text('helper')->comment('Locked: name and phone of who helps');
            $table->foreignUuid('helper_id')->nullable()->comment('Account that said yes')->constrained('accounts');
            $table->text('call')->comment('Locked: whom to call');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('state', 7)->default('asked')->comment('asked, on, refused or stopped');
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_by', 7)->nullable()->comment('patient or helper');
            $table->date('looked_on')->nullable();
            $table->timestampsTz();
            $table->index(['account_id', 'state']);
        });

        Schema::create('home_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('help_id')->constrained('home_helps')->cascadeOnDelete();
            $table->text('what')->comment('Locked');
            $table->boolean('medicine')->default(false);
            $table->jsonb('times');
            $table->jsonb('days')->comment('1 is Monday. Empty: each day');
            $table->date('from_on');
            $table->date('until_on')->nullable()->comment('Changed or taken away. The old lines keep it');
            $table->timestampsTz();
        });

        Schema::create('home_ticks', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('help_id')->constrained('home_helps')->cascadeOnDelete();
            $table->foreignUuid('task_id')->constrained('home_tasks')->cascadeOnDelete();
            $table->uuid('key')->unique();
            $table->date('day');
            $table->string('time', 7);
            $table->string('state', 4)->comment('done or not');
            $table->text('note')->nullable()->comment('Locked');
            $table->timestampTz('at')->comment('When it was tapped. It can be sent later');
            $table->timestampTz('created_at');
            $table->index(['help_id', 'day']);
        });
        DB::statement('revoke update, delete, truncate on care_plan_lines from bwm_app');
        DB::statement('revoke update, truncate on home_ticks from bwm_app');
    }

    public function down(): void
    {
        foreach (['home_ticks', 'home_tasks', 'home_helps', 'care_plan_lines', 'care_plan_steps', 'care_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
