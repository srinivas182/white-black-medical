<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Things to do for a patient, with a person and a day. And one named person for each result that cannot wait. */
return new class extends Migration
{
    private const array TABLES = ['follow_ups', 'follow_lines', 'result_duties', 'result_hands'];

    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->text('title')->comment('Locked');
            $table->uuid('for_id');
            $table->date('due_on');
            $table->string('source', 6)->comment('hand, result or order');
            $table->uuid('work_id')->nullable()->comment('The result it is about');
            $table->uuid('letter_id')->nullable()->comment('The next step that a doctor wrote for the patient');
            $table->uuid('test_id')->nullable()->comment('Ends by itself when this test is ordered again');
            $table->uuid('made_by');
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->string('ended', 5)->nullable()->comment('done, again: ordered again, or gone: not needed any more');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'done_at', 'due_on']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'letter_id']);
        });

        Schema::create('follow_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('follow_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'follow_id'])->references(['centre_id', 'id'])->on('follow_ups');
            $table->index(['centre_id', 'follow_id', 'id']);
        });

        Schema::create('result_duties', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id')->unique();
            $table->jsonb('people')->default('[]')->comment('Who is asked first when the person who ordered cannot be reached');
            $table->uuid('changed_by');
            $table->timestampsTz();
        });

        Schema::create('result_hands', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('work_id');
            $table->uuid('staff_id');
            $table->string('why', 5)->comment('A key of follow.json');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->index(['centre_id', 'work_id', 'id']);
        });

        Schema::table('lab_works', function (Blueprint $table): void {
            $table->uuid('holder_id')->nullable()->comment('Who has this result that cannot wait now');
            $table->timestampTz('holder_at')->nullable();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on follow_ups, result_duties from bwm_app');
        DB::statement('revoke update, delete, truncate on follow_lines, result_hands from bwm_app');
    }

    public function down(): void
    {
        Schema::table('lab_works', fn (Blueprint $table) => $table->dropColumn(['holder_id', 'holder_at']));
        array_map(Schema::dropIfExists(...), ['result_hands', 'result_duties', 'follow_lines', 'follow_ups']);
    }
};
