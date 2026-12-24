<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['rooms', 'work_hours', 'days_away', 'visits', 'waiting_list'];

    public function up(): void
    {
        // Needed for "same doctor and overlapping time". PostgreSQL lets the owner of a database turn it on.
        DB::statement('create extension if not exists btree_gist');

        Schema::create('rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 60);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index rooms_name_once on rooms (centre_id, lower(name))');

        Schema::create('work_hours', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->unsignedSmallInteger('weekday')->comment('1 is Monday, 7 is Sunday');
            $table->time('starts');
            $table->time('ends');
            $table->index(['centre_id', 'staff_member_id', 'weekday']);
        });
        DB::statement('alter table work_hours add constraint hours_go_forward check (starts < ends and weekday between 1 and 7)');

        Schema::create('days_away', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->date('first_day');
            $table->date('last_day');
            $table->index(['centre_id', 'staff_member_id', 'last_day']);
        });

        Schema::create('visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('staff_member_id');
            $table->uuid('service_id');
            $table->uuid('room_id')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('state', 12)->default('booked');
            $table->text('reason')->nullable()->comment('Locked: why the patient comes');
            $table->text('cancelled_because')->nullable()->comment('Locked');
            $table->timestampTz('arrived_at')->nullable();
            $table->timestampTz('inside_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->uuid('bill_id')->nullable();
            $table->uuid('key')->comment('Made by the screen, so a second tap never books twice');
            $table->uuid('booked_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'starts_at']);
            $table->index(['centre_id', 'patient_id', 'starts_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'service_id'])->references(['centre_id', 'id'])->on('services')->restrictOnDelete();
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('rooms')->restrictOnDelete();
        });
        DB::statement('alter table visits add constraint visit_goes_forward check (starts_at < ends_at)');

        // The database itself refuses two visits at the same time, also when two desks save in the same second.
        foreach (['staff_member_id' => 'one_visit_per_person', 'room_id' => 'one_visit_per_room', 'patient_id' => 'one_visit_per_patient'] as $column => $name) {
            DB::statement("alter table visits add constraint {$name} exclude using gist (centre_id with =, {$column} with =, tstzrange(starts_at, ends_at) with &&) where (state not in ('cancelled', 'missed'))");
        }

        Schema::create('waiting_list', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('service_id');
            $table->uuid('staff_member_id')->nullable()->comment('Empty: anybody is fine');
            $table->date('until');
            $table->string('part', 10)->comment('any, morning or afternoon');
            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'patient_id', 'service_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'service_id'])->references(['centre_id', 'id'])->on('services')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
