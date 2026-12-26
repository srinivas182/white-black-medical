<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Teeth, eyes and therapy. What says something about health is locked like a name. */
return new class extends Migration
{
    private const array TABLES = ['specialist_lines', 'tooth_marks', 'dental_plans', 'dental_items', 'eye_tests', 'glasses_scripts', 'glasses_orders', 'therapy_plans', 'therapy_exercises', 'therapy_sessions', 'therapy_ticks'];

    public function up(): void
    {
        $file = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->index(['centre_id', 'patient_id']);
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('specialist_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->string('area', 7)->comment('teeth, eyes or therapy');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'patient_id', 'area', 'id']);
        });

        Schema::create('dental_plans', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->string('state', 7)->default('draft')->comment('draft, offered, yes, no or ended');
            $table->text('about')->comment('Locked: title, other ways, risks');
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->date('until')->nullable()->comment('The price holds until this day');
            $table->date('offered_on')->nullable();
            $table->boolean('in_app')->default(false);
            $table->text('answer')->nullable()->comment('Locked: who said yes or no, and how');
            $table->timestampTz('answered_at')->nullable();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'state']);
        });

        Schema::create('dental_items', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('plan_id');
            $table->unsignedSmallInteger('step');
            $table->unsignedSmallInteger('position');
            $table->text('about')->comment('Locked: tooth, sides, what, words');
            $table->uuid('service_id')->nullable();
            $table->unsignedBigInteger('price_cents')->nullable()->comment('What the patient said yes to');
            $table->string('state', 7)->default('open')->comment('open, done or dropped');
            $table->date('done_on')->nullable();
            $table->uuid('done_by')->nullable();
            $table->text('why')->nullable()->comment('Locked: why it was left out, or words about it');
            $table->uuid('treatment_id')->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('dental_plans');
            $table->index(['centre_id', 'plan_id', 'step', 'position']);
            $table->index(['centre_id', 'state', 'done_on']);
        });

        // Never changed. A mistake is taken back with a second line.
        Schema::create('tooth_marks', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->text('about')->comment('Locked: tooth, what, sides, words, and what it settles');
            $table->uuid('undoes_id')->nullable()->unique();
            $table->uuid('item_id')->nullable()->comment('Work of a plan');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
        });

        Schema::create('eye_tests', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->date('tested_on');
            $table->text('body')->comment('Locked: reason, right eye, left eye, words');
            $table->uuid('corrects_id')->nullable()->unique();
            $table->text('why')->nullable()->comment('Locked');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
        });

        Schema::create('glasses_scripts', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->unsignedInteger('number');
            $table->uuid('test_id');
            $table->text('document')->comment('Locked: exactly this was signed');
            $table->string('signed', 8)->comment('paper, service or practice');
            $table->text('seal')->nullable()->comment('Locked');
            $table->date('day');
            $table->date('ends_on');
            $table->uuid('signed_by');
            $table->boolean('in_app')->default(true);
            $table->timestampTz('stopped_at')->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->text('stopped_because')->nullable()->comment('Locked');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'number']);
        });

        Schema::create('glasses_orders', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('script_id');
            $table->text('about')->comment('Locked: frame, from whom, words');
            $table->string('state', 9)->default('ordered');
            $table->date('ordered_on');
            $table->date('due_on');
            $table->date('collected_on')->nullable();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'script_id'])->references(['centre_id', 'id'])->on('glasses_scripts');
            $table->index(['centre_id', 'state', 'due_on']);
        });

        Schema::create('therapy_plans', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->string('state', 5)->default('on')->comment('on or ended');
            $table->text('about')->comment('Locked: kind, problem, goal, what is measured, start and target');
            $table->text('agreed')->comment('Locked');
            $table->unsignedSmallInteger('sessions');
            $table->unsignedSmallInteger('stop_at')->comment('Pain from 0 to 10 at which the patient stops. The therapist sets it');
            $table->boolean('in_app');
            $table->text('alert')->nullable()->comment('Locked: pain at home that nobody looked at yet');
            $table->timestampTz('alert_at')->nullable();
            $table->text('ended')->nullable()->comment('Locked');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'state']);
        });

        Schema::create('therapy_exercises', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('plan_id');
            $table->text('about')->comment('Locked: name, how, how much');
            $table->jsonb('days')->comment('1 is Monday. Empty: each day');
            $table->date('from_on');
            $table->date('until_on')->nullable();
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('therapy_plans');
            $table->index(['centre_id', 'plan_id']);
        });

        Schema::create('therapy_sessions', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('plan_id');
            $table->date('day');
            $table->text('body')->comment('Locked: value, pain, words. For a line that takes back: why');
            $table->uuid('undoes_id')->nullable()->unique();
            $table->uuid('treatment_id')->nullable();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('therapy_plans');
            $table->index(['centre_id', 'plan_id', 'day']);
            $table->index(['centre_id', 'day']);
        });

        // What the patient tapped at home. Never changed: the last tap of a day counts.
        Schema::create('therapy_ticks', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('plan_id');
            $table->uuid('exercise_id');
            $table->date('day');
            $table->text('body')->comment('Locked: done or not, pain, a note');
            $table->uuid('key')->unique();
            $table->timestampTz('at');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('therapy_plans');
            $table->foreign(['centre_id', 'exercise_id'])->references(['centre_id', 'id'])->on('therapy_exercises');
            $table->index(['centre_id', 'plan_id', 'day']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
        }

        foreach (['specialist_lines', 'tooth_marks', 'eye_tests', 'therapy_sessions', 'therapy_ticks'] as $table) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        foreach (['specialist_lines', 'tooth_marks', 'dental_items', 'dental_plans', 'glasses_orders', 'glasses_scripts', 'eye_tests', 'therapy_ticks', 'therapy_sessions', 'therapy_exercises', 'therapy_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
