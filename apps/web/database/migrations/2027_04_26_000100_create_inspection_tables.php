<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Inspectors: who was let in and who checked the card, what they may see, each look, what they found, and how it was repaired. */
return new class extends Migration
{
    private const array TABLES = ['inspections', 'inspection_files', 'inspection_looks', 'inspection_asks', 'inspection_findings', 'inspection_lines'];

    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->string('office', 20)->comment('Key of inspect.json, or other');
            $table->text('about')->comment('Locked. Office, law, why, name and card of the inspector, letter');
            $table->jsonb('subjects')->comment('Lists that may be seen');
            $table->date('records_from');
            $table->date('records_until');
            $table->date('from');
            $table->date('until');
            $table->boolean('called')->comment('Somebody has called the office to ask if this person works there');
            $table->uuid('checked_by')->comment('Who has seen the card and the letter');
            $table->timestampTz('checked_at');
            $table->string('state', 6)->comment('open or closed');
            $table->string('code_print', 64)->nullable()->comment('Empty: no page for the inspector');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_why', 6)->nullable()->comment('centre or codes');
            $table->date('report_on')->nullable()->comment('The findings came in writing on this day');
            $table->date('answered_on')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
        });

        // Only so that the link finds the centre. No name and no office may ever stand here.
        Schema::create('inspection_links', function (Blueprint $table): void {
            $table->string('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('inspection_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::create('inspection_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('inspection_id');
            $table->uuid('patient_id');
            $table->unsignedSmallInteger('number')->comment('Patient 1, 2, 3 in this inspection');
            $table->jsonb('parts');
            $table->date('from');
            $table->date('until');
            $table->text('why')->comment('Locked. Which question this file answers');
            $table->boolean('named');
            $table->string('quiet', 200)->nullable()->comment('Why the patient sees it only after the end');
            $table->string('state', 6)->comment('wanted, ready, no or off');
            $table->text('body')->nullable()->comment('Locked. A copy of that moment');
            $table->uuid('asked_by');
            $table->uuid('done_by')->nullable()->comment('Who may read notes, and has released it');
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'inspection_id', 'number']);
            $table->foreign(['centre_id', 'inspection_id'])->references(['centre_id', 'id'])->on('inspections');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'patient_id']);
        });

        Schema::create('inspection_looks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('inspection_id');
            $table->uuid('file_id')->nullable();
            $table->string('what', 10)->comment('opened, wrong, file, or the key of a list');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'inspection_id'])->references(['centre_id', 'id'])->on('inspections');
            $table->foreign(['centre_id', 'file_id'])->references(['centre_id', 'id'])->on('inspection_files');
            $table->index(['centre_id', 'inspection_id']);
            $table->index(['centre_id', 'file_id']);
        });

        Schema::create('inspection_asks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('inspection_id');
            $table->uuid('key');
            $table->text('words');
            $table->text('answer')->nullable();
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'inspection_id'])->references(['centre_id', 'id'])->on('inspections');
        });

        Schema::create('inspection_findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('inspection_id');
            $table->uuid('key');
            $table->unsignedSmallInteger('number');
            $table->string('subject', 10)->comment('Key of a list, or other');
            $table->string('weight', 4)->comment('now, must or tip');
            $table->text('words')->comment('Locked. Never changed after it was written');
            $table->boolean('by_inspector')->comment('Written on the page, not typed by the centre');
            $table->date('due_on');
            $table->uuid('for_id')->nullable();
            $table->string('state', 6)->comment('open, done or closed');
            $table->text('proof')->nullable();
            $table->uuid('done_by')->nullable();
            $table->date('done_on')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->boolean('closed_by_inspector')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'inspection_id', 'number']);
            $table->foreign(['centre_id', 'inspection_id'])->references(['centre_id', 'id'])->on('inspections');
            $table->index(['centre_id', 'state', 'due_on']);
            $table->index(['centre_id', 'for_id']);
        });

        Schema::create('inspection_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('inspection_id');
            $table->uuid('finding_id')->nullable();
            $table->text('words');
            $table->text('actor');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'inspection_id'])->references(['centre_id', 'id'])->on('inspections');
            $table->foreign(['centre_id', 'finding_id'])->references(['centre_id', 'id'])->on('inspection_findings');
            $table->index(['centre_id', 'inspection_id']);
        });

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on inspection_looks, inspection_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['inspection_links', ...array_reverse(self::TABLES)]);
    }
};
