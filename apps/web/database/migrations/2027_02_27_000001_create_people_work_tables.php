<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** People at work: days off, start and end, training. And calls with call-backs. No pay, no illness, no sound of a call. */
return new class extends Migration
{
    private const array TABLES = ['staff_works', 'staff_leaves', 'staff_trainings', 'staff_learned', 'phone_calls', 'phone_tries'];

    public function up(): void
    {
        $start = function (Blueprint $table, bool $person = true): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);

            if ($person) {
                $table->uuid('staff_member_id');
            }
        };

        Schema::create('staff_works', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->date('started_on')->nullable();
            $table->date('last_on')->nullable()->comment('Last day of work. The day after, access stops');
            $table->uuid('ended_by')->nullable()->comment('Who wrote the last day down');
            $table->unsignedTinyInteger('week')->default(5)->comment('Days of work in a week');
            $table->unsignedSmallInteger('yearly')->default(15)->comment('Working days of leave in a year');
            $table->timestampsTz();
            $table->unique(['centre_id', 'staff_member_id']);
        });

        Schema::create('staff_leaves', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('kind', 6)->comment('Only for the person and whoever looks after people');
            $table->date('first_day');
            $table->date('last_day');
            $table->unsignedSmallInteger('days')->comment('Working days');
            $table->string('state', 5)->default('asked')->comment('asked, yes, no or back');
            $table->text('words')->nullable()->comment('Locked. No illness');
            $table->text('answer')->nullable()->comment('Locked');
            $table->boolean('proof')->default(false)->comment('A paper was seen. The paper itself is not kept');
            $table->uuid('cover_id')->nullable();
            $table->uuid('days_away_id')->nullable()->comment('The line in the diary');
            $table->uuid('asked_by');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'staff_member_id', 'first_day']);
            $table->index(['centre_id', 'state', 'last_day']);
        });

        Schema::create('staff_trainings', function (Blueprint $table) use ($start): void {
            $start($table, false);
            $table->string('title', 80);
            $table->unsignedSmallInteger('months')->nullable()->comment('Again after so many months. Null: once');
            $table->jsonb('roles')->comment('Empty: everybody');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement('create unique index staff_trainings_title on staff_trainings (centre_id, lower(title)) where active');

        Schema::create('staff_learned', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('training_id');
            $table->date('day');
            $table->date('ends_on')->nullable();
            $table->text('proof')->comment('Locked: who gave it, number of the paper');
            $table->boolean('gone')->default(false)->comment('Written down by mistake');
            $table->boolean('reminded')->default(false);
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'training_id'])->references(['centre_id', 'id'])->on('staff_trainings');
            $table->index(['centre_id', 'training_id', 'staff_member_id']);
        });

        Schema::create('phone_calls', function (Blueprint $table) use ($start): void {
            $start($table, false);
            $table->uuid('patient_id')->nullable()->comment('Known only after the check, or for a colleague who is away');
            $table->string('way', 6)->comment('in, out or missed');
            $table->string('about', 8);
            $table->text('name')->nullable()->comment('Locked: how the caller said it');
            $table->text('phone')->nullable()->comment('Locked');
            $table->string('phone_mark', 32)->nullable();
            $table->text('words')->nullable()->comment('Locked. No health words');
            $table->string('state', 4)->default('open')->comment('open or done');
            $table->string('ended', 9)->nullable();
            $table->uuid('owner_id')->nullable()->comment('Who has to call. Null: whoever is free');
            $table->date('next_on')->nullable()->comment('Call back on this day. Null: on the line now');
            $table->string('part', 9)->default('any');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->unsignedSmallInteger('wrongs')->default(0)->comment('Checks that did not fit');
            $table->timestampTz('proven_at')->nullable();
            $table->uuid('proven_by')->nullable();
            $table->uuid('made_by')->nullable()->comment('Null: the phone service');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->index(['centre_id', 'state', 'next_on']);
            $table->index(['centre_id', 'phone_mark']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('phone_tries', function (Blueprint $table) use ($start): void {
            $start($table, false);
            $table->uuid('call_id');
            $table->string('what', 9);
            $table->text('note')->nullable()->comment('Locked. No health words');
            $table->uuid('made_by')->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'call_id'])->references(['centre_id', 'id'])->on('phone_calls');
            $table->index(['centre_id', 'call_id']);
            $table->index(['centre_id', 'made_by', 'created_at']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke update, delete, truncate on phone_tries from bwm_app');
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
