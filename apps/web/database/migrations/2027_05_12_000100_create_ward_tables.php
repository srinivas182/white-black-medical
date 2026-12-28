<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Wards, beds, stays, and who works where. */
return new class extends Migration
{
    private const array TABLES = ['wards', 'beds', 'stays', 'bed_times', 'ward_shifts', 'ward_needs', 'ward_duties'];

    public function up(): void
    {
        $start = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('wards', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('name', 60);
            $table->string('kind', 60)->default('')->comment('In the words of the hospital');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
        DB::statement('create unique index wards_name_once on wards (centre_id, lower(name))');

        Schema::create('beds', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('ward_id');
            $table->string('name', 20);
            $table->string('state', 10)->default('open')->comment('open, cleaning, repair or closed. Taken stands in bed_times');
            $table->string('words', 120)->default('')->comment('Why it is closed. Nothing about a patient');
            $table->string('state_by', 120)->default('');
            $table->timestampTz('state_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });
        DB::statement('create unique index beds_name_once on beds (centre_id, ward_id, lower(name)) where active');

        Schema::create('stays', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->unsignedInteger('number');
            $table->uuid('patient_id');
            $table->uuid('visit_id')->nullable()->comment('The visit that became a stay');
            $table->string('state', 8)->default('asked')->comment('asked, in, gone or no');
            $table->uuid('ward_id')->nullable()->comment('The ward that was asked for');
            $table->text('why')->comment('Locked');
            $table->uuid('asked_by');
            $table->timestampTz('asked_at');
            $table->uuid('in_by')->nullable();
            $table->timestampTz('in_at')->nullable();
            $table->uuid('ready_by')->nullable()->comment('Who said that the patient may go');
            $table->timestampTz('ready_at')->nullable();
            $table->string('way', 12)->nullable();
            $table->text('end_words')->nullable()->comment('Locked');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state', 'asked_at']);
            $table->index(['centre_id', 'patient_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });
        DB::statement("create unique index stays_one_open on stays (centre_id, patient_id) where state in ('asked', 'in')");

        Schema::create('bed_times', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->uuid('bed_id');
            $table->timestampTz('from_at', 6);
            $table->timestampTz('until_at', 6)->nullable();
            $table->string('why', 200)->default('')->comment('Why the patient moved. Nothing medical');
            $table->uuid('given_by');
            $table->uuid('freed_by')->nullable();
            $table->index(['centre_id', 'stay_id']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'bed_id'])->references(['centre_id', 'id'])->on('beds')->restrictOnDelete();
        });
        DB::statement('alter table bed_times add constraint bed_time_goes_forward check (until_at is null or from_at <= until_at)');

        // The database itself refuses two people in one bed, and one person in two beds.
        foreach (['bed_id' => 'one_person_per_bed', 'patient_id' => 'one_bed_per_person'] as $column => $name) {
            DB::statement("alter table bed_times add constraint {$name} exclude using gist (centre_id with =, {$column} with =, tstzrange(from_at, until_at) with &&)");
        }

        Schema::create('ward_shifts', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('name', 40);
            $table->time('starts');
            $table->time('ends')->comment('Before the start: on the next morning');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('ward_needs', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('ward_id');
            $table->uuid('shift_id');
            $table->unsignedSmallInteger('many')->comment('So many people the hospital wants on this shift');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'ward_id', 'shift_id']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
            $table->foreign(['centre_id', 'shift_id'])->references(['centre_id', 'id'])->on('ward_shifts')->restrictOnDelete();
        });

        Schema::create('ward_duties', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('ward_id');
            $table->uuid('shift_id');
            $table->date('day')->comment('The day on which the shift begins');
            $table->uuid('staff_member_id');
            $table->timestampTz('from_at');
            $table->timestampTz('until_at');
            $table->boolean('leads')->default(false);
            $table->uuid('made_by');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable()->comment('Taken out of the plan');
            $table->timestampsTz();
            $table->index(['centre_id', 'day']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
            $table->foreign(['centre_id', 'shift_id'])->references(['centre_id', 'id'])->on('ward_shifts')->restrictOnDelete();
        });
        DB::statement('alter table ward_duties add constraint one_duty_per_person exclude using gist (centre_id with =, staff_member_id with =, tstzrange(from_at, until_at) with &&) where (off_at is null)');

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
