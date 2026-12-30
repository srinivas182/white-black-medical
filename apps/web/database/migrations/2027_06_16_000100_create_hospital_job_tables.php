<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Jobs for porters, cleaning and kitchen, who got the tray, and what holds somebody back from going home. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = ['job_kinds' => 'name, "group", person, words, minutes, active, made_by, updated_at', 'hospital_jobs' => null, 'job_lines' => null, 'meal_trays' => null, 'leave_reasons' => 'name, who, active, made_by, updated_at', 'leave_holds' => 'ended_at, ended_by', 'leave_rides' => null];

    public function up(): void
    {
        Schema::create('job_kinds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('group', 8)->comment('carry, clean, kitchen or other');
            $table->boolean('person')->comment('A patient is taken somewhere, so somebody looks at the band first');
            $table->string('words', 300)->default('')->comment('How it is done here, in the words of the hospital');
            $table->unsignedSmallInteger('minutes')->nullable()->comment('How long it may wait, if the hospital wants to say so');
            $table->boolean('active')->default(true);
            $table->uuid('made_by');
            $table->timestampsTz(6);
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('hospital_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('kind_id');
            $table->uuid('stay_id')->nullable();
            $table->string('place', 120)->default('')->comment('Where to begin. Empty: at the bed of the stay');
            $table->string('goal', 120)->default('');
            $table->text('needs')->nullable()->comment('Locked. What the job needs, never an illness');
            $table->boolean('first');
            $table->timestampTz('at')->nullable()->comment('Not before');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'kind_id'])->references(['centre_id', 'id'])->on('job_kinds')->restrictOnDelete();
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('job_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('job_id');
            $table->string('kind', 5)->comment('take, begin, back, done or off');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'job_id'])->references(['centre_id', 'id'])->on('hospital_jobs')->restrictOnDelete();
            $table->index(['centre_id', 'job_id', 'id']);
        });
        DB::statement("alter table job_lines add constraint job_line_kind check (kind in ('take', 'begin', 'back', 'done', 'off') and (kind in ('back', 'off')) = (words is not null))");
        DB::statement("create unique index job_lines_ends_once on job_lines (centre_id, job_id) where kind in ('done', 'off')");

        Schema::create('meal_trays', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->date('day');
            $table->uuid('meal_id');
            $table->string('kind', 7)->comment('brought or left');
            $table->string('why', 6)->nullable();
            $table->boolean('asked')->default(false)->comment('Something did not fit, and the ward was asked first');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'meal_id'])->references(['centre_id', 'id'])->on('food_meals')->restrictOnDelete();
            $table->index(['centre_id', 'day', 'meal_id']);
        });
        DB::statement("alter table meal_trays add constraint meal_tray_kind check (kind in ('brought', 'left') and (kind = 'left') = (why is not null))");

        Schema::create('leave_reasons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('who', 80)->default('')->comment('Which team can solve it');
            $table->boolean('active')->default(true);
            $table->uuid('made_by');
            $table->timestampsTz(6);
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('leave_holds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('reason_id');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'reason_id'])->references(['centre_id', 'id'])->on('leave_reasons')->restrictOnDelete();
            $table->index(['centre_id', 'created_at']);
        });
        DB::statement('create unique index leave_holds_one on leave_holds (centre_id, stay_id, reason_id) where ended_at is null');

        Schema::create('leave_rides', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->string('kind', 10);
            $table->text('words')->nullable()->comment('Locked. Who comes, and the number to call');
            $table->timestampTz('at')->nullable();
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->index(['centre_id', 'stay_id', 'id']);
        });
        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['leave_rides', 'leave_holds', 'leave_reasons', 'meal_trays', 'job_lines', 'hospital_jobs', 'job_kinds']);
    }
};
