<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** After going home: questions of the hospital, things for the home, the report for the next doctor, and somebody who has died. */
return new class extends Migration
{
    private const array TABLES = ['patient_deaths', 'after_rules', 'after_lines', 'next_reports', 'next_doors', 'next_looks'];

    public function up(): void
    {
        Schema::create('patient_deaths', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->text('body')->comment('Locked. The day if it is known, and who told it');
            $table->uuid('staff_id');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable()->comment('It was a mistake');
            $table->text('off_why')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });
        DB::statement('create unique index patient_deaths_one on patient_deaths (centre_id, patient_id) where off_at is null');

        Schema::create('after_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->jsonb('body')->comment('Days, tries and questions of the hospital');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index after_rules_one on after_rules (centre_id) where signed_at is not null and off_at is null');
        DB::statement('alter table after_rules add constraint after_rule_two_people check (signed_by is null or signed_by <> made_by)');

        Schema::create('after_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('key');
            $table->string('kind', 6)->comment('asked, said, called, missed, seen, stop, thing or step');
            $table->text('body')->comment('Locked');
            $table->text('by')->comment('Locked');
            $table->uuid('staff_id')->nullable()->comment('Empty: the patient, or the program');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->index(['centre_id', 'stay_id', 'id']);
        });

        Schema::create('next_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('key');
            $table->text('body')->comment('Locked');
            $table->text('medicines')->nullable()->comment('Locked. The list for home on the day of the signature');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
        });
        DB::statement('create unique index next_reports_one on next_reports (centre_id, stay_id) where signed_at is not null and off_at is null');

        Schema::create('next_doors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('report_id');
            $table->uuid('key');
            $table->text('who')->comment('Locked. The one doctor, the practice and its phone');
            $table->string('state', 7)->default('asked')->comment('asked, yes, no, open or stopped');
            $table->text('answer')->nullable()->comment('Locked. Who said yes or no, and how');
            $table->timestampTz('answered_at')->nullable();
            $table->string('code_print', 64)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('until')->nullable();
            $table->string('stopped_why', 7)->nullable()->comment('centre, patient, codes, newer or died');
            $table->timestampTz('read_at')->nullable();
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'report_id'])->references(['centre_id', 'id'])->on('next_reports')->restrictOnDelete();
            $table->index(['centre_id', 'report_id']);
        });
        // Nobody outside can open anything without a yes.
        DB::statement("alter table next_doors add constraint next_door_needs_yes check (state <> 'open' or (answer is not null and answered_at is not null and code_print is not null and until is not null))");

        // Only so that the link finds the centre. No name may ever stand here.
        Schema::create('next_door_links', function (Blueprint $table): void {
            $table->string('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('door_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::create('next_looks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('door_id');
            $table->uuid('key');
            $table->string('what', 8)->comment('opened, wrong, took, asked or answered');
            $table->text('words')->nullable()->comment('Locked');
            $table->text('by')->comment('Locked');
            $table->uuid('staff_id')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'door_id'])->references(['centre_id', 'id'])->on('next_doors')->restrictOnDelete();
            $table->index(['centre_id', 'door_id', 'id']);
        });

        foreach (self::TABLES as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        DB::statement('grant update (off_by, off_at, off_why) on patient_deaths to bwm_app');
        DB::statement('grant update (signed_by, signed_at, off_by, off_at) on after_rules to bwm_app');
        DB::statement('grant update (medicines, signed_by, signed_at, off_by, off_at) on next_reports to bwm_app');
        DB::statement('grant update (state, answer, answered_at, code_print, tries, opened_at, until, stopped_why, read_at, updated_at) on next_doors to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['next_door_links', ...array_reverse(self::TABLES)]);
    }
};
