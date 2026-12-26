<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Results of the own laboratory. What was typed is never changed: a correction is a new version, and the old one stays. */
return new class extends Migration
{
    private const array TABLES = ['lab_machines', 'lab_machine_checks', 'lab_works', 'lab_results', 'lab_result_lines'];

    public function up(): void
    {
        $own = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('lab_machines', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->string('name', 80);
            $table->unsignedSmallInteger('hours')->comment('How long a good check counts. The laboratory says it');
            $table->jsonb('levels')->comment('What is measured in a check, and between which values it has to be. From the paper of the control');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('lab_machine_checks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('machine_id');
            $table->string('kind', 6)->comment('check, or closed by a person');
            $table->boolean('ok');
            $table->jsonb('values')->default('[]')->comment('With the limits of that day');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('done_by');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'machine_id'])->references(['centre_id', 'id'])->on('lab_machines');
            $table->index(['centre_id', 'machine_id', 'id']);
        });

        Schema::table('lab_tests', function (Blueprint $table): void {
            $table->jsonb('parts')->nullable()->comment('What a result looks like, with the ranges of this laboratory. Null: no results here');
            $table->uuid('parts_by')->nullable()->comment('Who compared the ranges');
            $table->date('parts_on')->nullable();
            $table->unsignedInteger('ready_minutes')->nullable()->comment('From arriving to released');
            $table->uuid('machine_id')->nullable();
            $table->boolean('careful')->default(false)->comment('Has rules of its own, such as an HIV test');
        });

        Schema::table('lab_samples', function (Blueprint $table): void {
            $table->jsonb('test_ids')->nullable();
            $table->string('check_way', 6)->nullable()->comment('said, paper or other: how the person was known');
        });

        Schema::create('lab_works', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('sample_id');
            $table->uuid('patient_id');
            $table->uuid('test_id');
            $table->text('test')->comment('Locked: the name on the day of the order');
            $table->uuid('machine_id')->nullable();
            $table->uuid('ordered_by');
            $table->boolean('urgent');
            $table->boolean('careful');
            $table->string('state', 5)->default('todo')->comment('todo, typed, out or off');
            $table->timestampTz('came_at');
            $table->timestampTz('due_at')->nullable();
            $table->unsignedSmallInteger('version')->default(0);
            $table->uuid('result_id')->nullable()->comment('Typed last');
            $table->uuid('typed_by')->nullable();
            $table->timestampTz('typed_at')->nullable();
            $table->uuid('released_id')->nullable()->comment('The version that counts');
            $table->timestampTz('released_at')->nullable();
            $table->timestampTz('first_out_at')->nullable();
            $table->string('flag', 4)->default('')->comment('Of the version that counts: empty, odd or call');
            $table->string('call', 4)->default('')->comment('open or done');
            $table->timestampTz('called_at')->nullable();
            $table->boolean('doubt')->default(false)->comment('A check of the machine failed after this was released');
            $table->uuid('seen_by')->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->uuid('shown_id')->nullable()->comment('The version that the patient sees');
            $table->uuid('shown_by')->nullable();
            $table->timestampTz('shown_at')->nullable();
            $table->text('advice')->nullable()->comment('Locked: words of the doctor for the patient');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'sample_id'])->references(['centre_id', 'id'])->on('lab_samples');
            $table->foreign(['centre_id', 'test_id'])->references(['centre_id', 'id'])->on('lab_tests');
            $table->unique(['centre_id', 'sample_id', 'test_id']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'call']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'machine_id', 'released_at']);
            $table->index(['centre_id', 'released_at']);
        });

        Schema::create('lab_results', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('work_id');
            $table->unsignedSmallInteger('version');
            $table->text('values')->comment('Locked: each value with the range that counted on that day');
            $table->text('words')->nullable()->comment('Locked: from the laboratory to the doctor');
            $table->text('reason')->nullable()->comment('Locked: why it was corrected');
            $table->uuid('machine_id')->nullable();
            $table->uuid('typed_by');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->unique(['centre_id', 'work_id', 'version']);
        });

        Schema::create('lab_result_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('work_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->index(['centre_id', 'work_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on lab_machines, lab_works from bwm_app');
        DB::statement('revoke update, delete, truncate on lab_machine_checks, lab_results, lab_result_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        Schema::table('lab_samples', fn (Blueprint $table) => $table->dropColumn(['test_ids', 'check_way']));
        Schema::table('lab_tests', fn (Blueprint $table) => $table->dropColumn(['parts', 'parts_by', 'parts_on', 'ready_minutes', 'machine_id', 'careful']));
    }
};
