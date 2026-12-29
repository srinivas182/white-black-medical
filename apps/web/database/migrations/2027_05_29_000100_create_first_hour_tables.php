<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The first hour in the emergency department: who came, what has to be done until when, and who took over from whom. */
return new class extends Migration
{
    /** Table inside a centre, and what may still change in it. */
    private const array TABLES = [
        'hour_forms' => 'signed_by, signed_at, off_by, off_at, updated_at',
        'arrivals' => 'who, patient_id, trip_id, ambulance_ask_id, with_id, state, ended_at, ended_by, ended_why, ended_words',
        'arrival_lines' => null,
        'arrival_tasks' => 'done_by, done_at, off_by, off_at, end_words',
        'arrival_handovers' => 'taken_by, taken_at, back_at',
    ];

    public function up(): void
    {
        Schema::create('hour_forms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 8)->comment('set or handover');
            $table->uuid('replaces_id')->nullable()->comment('The version before this one');
            $table->string('name', 120);
            $table->jsonb('lines')->comment('What the hospital wrote. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('hour_forms')->restrictOnDelete();
        });
        DB::statement('alter table hour_forms add constraint hour_form_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)');
        DB::statement("create unique index hour_forms_one_handover on hour_forms (centre_id) where kind = 'handover' and signed_at is not null and off_at is null");
        DB::statement(<<<'SQL'
            create function hour_form_stays() returns trigger language plpgsql as $$
            begin
                if old.signed_at is not null and (new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at) then
                    raise exception 'A signed form cannot be changed. Write a new version.';
                end if;
                return new;
            end $$
            SQL);
        DB::statement('create trigger hour_form_stays before update on hour_forms for each row execute function hour_form_stays()');

        Schema::create('arrivals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->unsignedInteger('number');
            $table->text('who')->comment('Locked. Name, age and sex, or nobody knows');
            $table->text('what')->comment('Locked. Why somebody came');
            $table->string('way', 9);
            $table->timestampTz('came_at');
            $table->uuid('patient_id')->nullable();
            $table->uuid('trip_id')->nullable();
            $table->uuid('ambulance_ask_id')->nullable();
            $table->uuid('made_by');
            $table->uuid('with_id')->comment('Who looks after the patient now');
            $table->string('state', 4)->default('on')->comment('on, over or off');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->string('ended_why', 5)->nullable();
            $table->text('ended_words')->nullable()->comment('Locked. Where to');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'trip_id']);
            $table->unique(['centre_id', 'ambulance_ask_id']);
            $table->index(['centre_id', 'state', 'came_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        Schema::create('arrival_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('arrival_id');
            $table->uuid('key');
            $table->string('kind', 9)->comment('came, who, file, trip, ambulance, values, words, set, task, done, not, asks, back, took, end, card, mustnot or notso');
            $table->text('body')->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
            $table->index(['centre_id', 'arrival_id', 'id']);
        });

        Schema::create('arrival_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('arrival_id');
            $table->uuid('form_id')->nullable()->comment('Null: one person wrote it for this patient');
            $table->string('kind', 7);
            $table->text('words')->comment('Locked');
            $table->unsignedSmallInteger('place');
            $table->timestampTz('due_at')->nullable()->comment('Only from the signed minutes of the hospital, counted from the door');
            $table->uuid('made_by');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->text('end_words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
            $table->foreign(['centre_id', 'form_id'])->references(['centre_id', 'id'])->on('hour_forms')->restrictOnDelete();
            $table->index(['centre_id', 'arrival_id']);
        });
        DB::statement('alter table arrival_tasks add constraint arrival_task_ends_once check ((done_at is null) = (done_by is null) and (off_at is null) = (off_by is null) and (done_at is null or off_at is null))');

        Schema::create('arrival_handovers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('arrival_id');
            $table->uuid('key');
            $table->uuid('form_id')->nullable();
            $table->text('body')->comment('Locked. The fields as they were called on that day, with the words');
            $table->text('goes')->nullable()->comment('Locked. Where the patient goes. Null: stays here with somebody else');
            $table->uuid('made_by');
            $table->uuid('taken_by')->nullable();
            $table->timestampTz('taken_at')->nullable();
            $table->timestampTz('back_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
        });
        DB::statement('alter table arrival_handovers add constraint somebody_else_takes_over check ((taken_by is null) = (taken_at is null) and taken_by is distinct from made_by and (taken_at is null or back_at is null))');
        DB::statement('create unique index arrival_handovers_one on arrival_handovers (centre_id, arrival_id) where taken_at is null and back_at is null');

        // The card of a patient opens for a trip, or for somebody who has arrived. One of both.
        DB::statement('alter table emergency_looks alter column trip_id drop not null');
        Schema::table('emergency_looks', function (Blueprint $table): void {
            $table->uuid('arrival_id')->nullable();
            $table->text('words')->nullable()->comment('Locked. The reason in own words. The patient reads it');
            $table->index(['arrival_id', 'staff_member_id']);
        });
        DB::statement('alter table emergency_looks add constraint look_is_for_one check ((trip_id is null) <> (arrival_id is null))');

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        DB::statement('alter table emergency_looks drop constraint look_is_for_one');
        Schema::table('emergency_looks', fn (Blueprint $table) => $table->dropColumn(['arrival_id', 'words']));
        DB::statement('delete from emergency_looks where trip_id is null');
        DB::statement('alter table emergency_looks alter column trip_id set not null');

        foreach (['arrival_handovers', 'arrival_tasks', 'arrival_lines', 'arrivals', 'hour_forms'] as $name) {
            Schema::dropIfExists($name);
        }

        DB::statement('drop function if exists hour_form_stays()');
    }
};
