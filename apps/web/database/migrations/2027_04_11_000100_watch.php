<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who looks after the program day and night, and the other cells. Nothing here belongs to a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_minutes', function (Blueprint $table): void {
            $table->timestampTz('minute')->primary();

            foreach (['pages', 'errors', 'slow', 'sent', 'unsent'] as $what) {
                $table->unsignedInteger($what)->default(0);
            }
        });

        Schema::create('watch_checks', function (Blueprint $table): void {
            $table->string('kind', 20);
            $table->string('about', 60)->default('')->comment('For example the name of the other cell');
            $table->boolean('ok');
            $table->string('words', 300);
            $table->unsignedInteger('in_row')->comment('How many times the same answer');
            $table->timestampTz('looked_at');
            $table->primary(['kind', 'about']);
        });

        Schema::create('alarms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->string('about', 60)->default('');
            $table->string('level', 5);
            $table->string('words', 300);
            $table->unsignedSmallInteger('step')->default(0)->comment('How many times somebody was called');
            $table->timestampTz('called_at')->nullable();
            $table->foreignUuid('taken_by')->nullable()->constrained('hq_members')->restrictOnDelete();
            $table->timestampTz('taken_at')->nullable();
            $table->timestampTz('ended_at')->nullable()->index();
            $table->string('lesson', 500)->nullable()->comment('What it was');
            $table->timestampTz('created_at')->index();
        });
        DB::statement('create unique index alarms_one_open on alarms (kind, about) where ended_at is null');

        Schema::create('alarm_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('alarm_id')->constrained('alarms')->restrictOnDelete();
            $table->foreignUuid('hq_member_id')->index()->constrained('hq_members')->restrictOnDelete();
            $table->boolean('went_out');
            $table->timestampTz('created_at');
            $table->index('alarm_id');
        });

        Schema::create('alarm_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('alarm_id')->index()->constrained('alarms')->restrictOnDelete();
            $table->string('by', 120);
            $table->string('words', 500);
            $table->timestampTz('created_at');
        });

        Schema::create('duty_weeks', function (Blueprint $table): void {
            $table->date('start')->primary()->comment('A Monday. The week changes at 08:00');
            $table->foreignUuid('first_id')->constrained('hq_members')->restrictOnDelete();
            $table->foreignUuid('second_id')->nullable()->constrained('hq_members')->restrictOnDelete();
            $table->string('by', 120);
            $table->timestampsTz();
        });

        Schema::create('cells', function (Blueprint $table): void {
            $table->string('name', 30)->primary();
            $table->string('title', 80);
            $table->string('address', 200);
            $table->text('secret')->comment('Encrypted. Both cells know the same one');
            $table->jsonb('report')->nullable()->comment('What the cell said last: numbers only');
            $table->timestampTz('said_at')->nullable()->comment('By the clock of that cell');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('revoke delete, truncate on alarms, duty_weeks from bwm_app');
        DB::statement('revoke update, delete, truncate on alarm_calls, alarm_notes from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['cells', 'duty_weeks', 'alarm_notes', 'alarm_calls', 'alarms', 'watch_checks', 'watch_minutes']);
    }
};
