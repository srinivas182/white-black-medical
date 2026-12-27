<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Results in plain words: what the doctor chose for the patient, an own voice, and questions about one result. */
return new class extends Migration
{
    private const array TABLES = ['result_letters', 'result_talks', 'plain_tests', 'plain_phrases'];

    public function up(): void
    {
        Schema::create('result_letters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('work_id');
            $table->uuid('result_id')->comment('The version that the patient saw');
            $table->string('head', 5)->comment('A key of plain.json');
            $table->string('next', 5)->comment('A key of plain.json');
            $table->date('next_on')->nullable();
            $table->string('lang', 3)->comment('In which language the doctor wrote and spoke');
            $table->unsignedInteger('voice_bytes')->nullable();
            $table->string('voice_kind', 4)->nullable()->comment('webm, ogg or mp4');
            $table->unsignedSmallInteger('voice_seconds')->nullable();
            $table->uuid('shown_by');
            $table->timestampTz('opened_at')->nullable()->comment('The patient opened it for the first time');
            $table->timestampTz('clear_at')->nullable()->comment('The patient said that it is clear');
            $table->timestampTz('asked_at')->nullable()->comment('The oldest question without an answer');
            $table->timestampTz('answered_at')->nullable()->comment('An answer that the patient has not seen');
            $table->timestampTz('called_at')->nullable()->comment('Not opened, so somebody called');
            $table->timestampTz('gone_at')->nullable()->comment('Taken back, or a newer one took its place');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->index(['centre_id', 'work_id']);
            $table->index(['centre_id', 'asked_at']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('result_talks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('work_id');
            $table->uuid('letter_id');
            $table->string('side', 7)->comment('patient or centre');
            $table->string('way', 5)->default('app')->comment('app, or phone: what was said in a call');
            $table->text('words')->comment('Locked');
            $table->text('name')->comment('Locked');
            $table->uuid('staff_id')->nullable();
            $table->uuid('key')->comment('A slow line sends it twice');
            $table->unsignedInteger('waited')->nullable()->comment('Minutes from the question to this answer');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'letter_id'])->references(['centre_id', 'id'])->on('result_letters');
            $table->index(['centre_id', 'work_id', 'id']);
        });

        Schema::create('plain_tests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('test_id');
            $table->string('about', 400)->comment('What this test looks at. Written by the centre, never by us');
            $table->jsonb('parts')->default('{}')->comment('The same for single values, by their key');
            $table->uuid('written_by');
            $table->uuid('checked_by')->nullable()->comment('Without a doctor who read it, no patient sees it');
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'test_id']);
            $table->foreign(['centre_id', 'test_id'])->references(['centre_id', 'id'])->on('lab_tests');
        });

        Schema::create('plain_phrases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('title', 60);
            $table->string('words', 600);
            $table->uuid('made_by');
            $table->boolean('gone')->default(false);
            $table->timestampsTz();
            $table->index(['centre_id', 'gone']);
        });

        Schema::table('lab_works', function (Blueprint $table): void {
            $table->timestampTz('told_at')->nullable()->comment('The patient heard it another way than in the app');
            $table->index(['centre_id', 'shown_at', 'released_at']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on result_letters, plain_tests, plain_phrases from bwm_app');
        DB::statement('revoke update, delete, truncate on result_talks from bwm_app');
    }

    public function down(): void
    {
        Schema::table('lab_works', function (Blueprint $table): void {
            $table->dropIndex(['centre_id', 'shown_at', 'released_at']);
            $table->dropColumn('told_at');
        });
        array_map(Schema::dropIfExists(...), ['plain_phrases', 'plain_tests', 'result_talks', 'result_letters']);
    }
};
