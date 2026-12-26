<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Causes and lessons, looking around, tasks with a person and a day, and infections. */
return new class extends Migration
{
    private const array TABLES = ['quality_lists', 'quality_rounds', 'quality_tasks', 'lessons', 'lesson_reads', 'infection_kinds', 'infections', 'infection_alarms'];

    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->jsonb('causes')->default('[]')->comment('Keys only, no words');
        });

        Schema::create('quality_lists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('kind', 5)->comment('ticks, or hands: counted');
            $table->jsonb('lines')->comment('Key and text');
            $table->unsignedSmallInteger('every')->comment('Days');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('quality_rounds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('list_id');
            $table->string('place', 60);
            $table->jsonb('answers')->comment('The lines as they were that day, with the answer. Never who was watched');
            $table->text('words')->nullable()->comment('Locked');
            $table->unsignedInteger('good');
            $table->unsignedInteger('seen')->comment('Without what did not apply');
            $table->uuid('done_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'list_id'])->references(['centre_id', 'id'])->on('quality_lists');
            $table->index(['centre_id', 'list_id', 'created_at']);
        });

        Schema::create('quality_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('incident_id')->nullable();
            $table->uuid('round_id')->nullable();
            $table->uuid('alarm_id')->nullable();
            $table->text('title')->comment('Locked');
            $table->uuid('for_id')->comment('Who does it');
            $table->date('due_on');
            $table->uuid('made_by');
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->text('note')->nullable()->comment('Locked');
            $table->date('ask_on')->nullable()->comment('Did it help?');
            $table->boolean('helped')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'incident_id'])->references(['centre_id', 'id'])->on('incidents');
            $table->foreign(['centre_id', 'round_id'])->references(['centre_id', 'id'])->on('quality_rounds');
            $table->index(['centre_id', 'for_id', 'done_at']);
            $table->index(['centre_id', 'done_at', 'due_on']);
        });

        Schema::create('lessons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('incident_id')->nullable();
            $table->text('title')->comment('Locked');
            $table->text('words')->comment('Locked. Without names');
            $table->uuid('made_by');
            $table->timestampTz('gone_at')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'incident_id'])->references(['centre_id', 'id'])->on('incidents');
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('lesson_reads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('lesson_id');
            $table->uuid('staff_member_id');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'lesson_id'])->references(['centre_id', 'id'])->on('lessons');
            $table->unique(['centre_id', 'lesson_id', 'staff_member_id']);
        });

        Schema::create('infection_kinds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80)->comment('Written by the centre');
            $table->unsignedSmallInteger('least')->comment('From so many on it can be more than usual');
            $table->unsignedSmallInteger('days')->comment('Counted over so many days');
            $table->unsignedSmallInteger('report')->default(0)->comment('Hours to report it, from the official list. 0: not on it');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('infections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('kind_id');
            $table->uuid('patient_id')->nullable()->comment('Null: a colleague or visitor, without a name');
            $table->string('who', 8)->comment('patient, staff or visitor');
            $table->date('began_on');
            $table->boolean('sure')->default(false)->comment('Said by a doctor or a laboratory');
            $table->string('from', 8)->comment('here, outside or unknown');
            $table->string('place', 60)->default('');
            $table->boolean('apart')->default(false)->comment('Keep away from others');
            $table->text('words')->nullable()->comment('Locked');
            $table->unsignedSmallInteger('report')->default(0)->comment('Hours, as the kind said on that day');
            $table->timestampTz('reported_at')->nullable();
            $table->uuid('reported_by')->nullable();
            $table->text('report_number')->nullable()->comment('Locked');
            $table->date('over_on')->nullable();
            $table->boolean('wrong')->default(false)->comment('It was something else. Not counted');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'kind_id'])->references(['centre_id', 'id'])->on('infection_kinds');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->index(['centre_id', 'kind_id', 'began_on']);
            $table->index(['centre_id', 'patient_id']);
        });

        Schema::create('infection_alarms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('kind_id');
            $table->unsignedSmallInteger('count')->comment('So many when it began');
            $table->unsignedSmallInteger('usual')->comment('Tenths, over the same number of days before');
            $table->timestampTz('over_at')->nullable();
            $table->uuid('over_by')->nullable();
            $table->text('words')->nullable()->comment('Locked. What was found and done');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'kind_id'])->references(['centre_id', 'id'])->on('infection_kinds');
        });
        DB::statement('create unique index infection_alarms_one_open on infection_alarms (centre_id, kind_id) where over_at is null');
        Schema::table('quality_tasks', fn (Blueprint $table) => $table->foreign(['centre_id', 'alarm_id'])->references(['centre_id', 'id'])->on('infection_alarms'));

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke update, delete, truncate on quality_rounds, lesson_reads from bwm_app');
        DB::statement('revoke delete, truncate on quality_lists, quality_tasks, lessons, infection_kinds, infections, infection_alarms from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['quality_tasks', 'infection_alarms', 'infections', 'infection_kinds', 'lesson_reads', 'lessons', 'quality_rounds', 'quality_lists']);
        Schema::table('incidents', fn (Blueprint $table) => $table->dropColumn('causes'));
    }
};
