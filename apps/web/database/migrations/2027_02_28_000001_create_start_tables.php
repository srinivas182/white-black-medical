<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Easy start: how far a new centre is, a practice centre of its own, and an old list of patients. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', function (Blueprint $table): void {
            $table->uuid('practice_of')->nullable()->comment('Made-up patients for the team of this centre. Status practice, never active');
            $table->index('practice_of');
        });
        DB::statement("create unique index centres_one_practice on centres (practice_of) where status = 'practice'");
        DB::statement("alter table centres add constraint centres_practice_is_never_active check (practice_of is null or status in ('practice', 'retired'))");

        Schema::table('patients', function (Blueprint $table): void {
            $table->string('old_number', 40)->nullable()->comment('File number of the system before this one');
            $table->index(['centre_id', 'old_number']);
        });

        // Read by HQ. Only which steps are done, and a number. Nothing about a person.
        Schema::create('centre_starts', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->jsonb('done');
            $table->jsonb('skipped');
            $table->unsignedInteger('patients')->default(0);
            $table->timestampTz('moved_at')->comment('The last new step');
            $table->timestampTz('seen_at')->nullable()->comment('The first patient was seen');
            $table->timestampTz('ready_at')->nullable();
            $table->string('note', 300)->nullable()->comment('Of HQ');
            $table->date('next_on')->nullable()->comment('HQ calls again');
            $table->string('noted_by')->nullable();
            $table->timestampsTz();
            $table->foreign('for_centre_id')->references('id')->on('centres')->cascadeOnDelete();
            $table->index(['ready_at', 'moved_at']);
        });

        Schema::create('patient_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->text('file')->comment('Locked: name of the file');
            $table->string('state', 8)->default('columns')->comment('columns, checking, look, saving, done, undone or thrown');
            $table->text('columns')->nullable()->comment('Locked: headings with a few samples. Empty after the end');
            $table->jsonb('fields')->nullable()->comment('Which column is what');
            $table->string('date_order', 3)->default('dmy');
            $table->unsignedInteger('rows');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('patient_import_rows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('import_id');
            $table->unsignedInteger('line')->comment('As in the file');
            $table->text('raw')->nullable()->comment('Locked: the line. Empty after the end');
            $table->text('person')->nullable()->comment('Locked: how it would be saved. Empty after the end');
            $table->string('state', 6)->default('new')->comment('new, ok, error, maybe, same, saved, left, kept or undone');
            $table->jsonb('words')->comment('What is wrong. Never a value of the line');
            $table->boolean('take')->default(false)->comment('A person said: this is somebody else');
            $table->uuid('patient_id')->nullable();
            $table->foreign(['centre_id', 'import_id'])->references(['centre_id', 'id'])->on('patient_imports')->cascadeOnDelete();
            $table->unique(['import_id', 'line']);
            $table->index(['centre_id', 'import_id', 'state']);
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('patient_imports');
        $separation->protect('patient_import_rows');
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_import_rows');
        Schema::dropIfExists('patient_imports');
        Schema::dropIfExists('centre_starts');
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('old_number'));
        DB::statement('alter table centres drop constraint centres_practice_is_never_active');
        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn('practice_of'));
    }
};
