<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The own laboratory beside the system of before: what that one says, each difference with its reason, and who has signed. */
return new class extends Migration
{
    private const array TABLES = ['lab_trials', 'lab_trial_tests', 'lab_trial_limits', 'lab_trial_says', 'lab_trial_rows', 'lab_trial_answers', 'lab_trial_signs'];

    public function up(): void
    {
        Schema::create('lab_trials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('system', 80)->comment('Name of the other system');
            $table->date('from_on');
            $table->date('to_on')->comment('The last day that has to be over before somebody signs');
            $table->unsignedSmallInteger('least')->comment('So many results of each test, as the laboratory wants it');
            $table->jsonb('names')->default('{}')->comment('What the other system calls our tests');
            $table->uuid('made_by');
            $table->timestampTz('ended_at')->nullable()->comment('All tests are signed, and the other system is switched off');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('lab_trial_tests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('trial_id');
            $table->uuid('test_id');
            $table->boolean('open')->default(false)->comment('Taken out before anything was compared: it is as before the trial');
            $table->timestampsTz();
            $table->unique(['centre_id', 'trial_id', 'test_id']);
            $table->index(['centre_id', 'test_id']);
            $table->foreign(['centre_id', 'trial_id'])->references(['centre_id', 'id'])->on('lab_trials');
        });

        Schema::create('lab_trial_limits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('test_id');
            $table->string('part', 40)->comment('Key of the value inside the test');
            $table->string('kind', 5)->comment('plain, share or same');
            $table->string('amount', 12)->default('');
            $table->string('source', 200)->comment('Where the laboratory has it from');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'test_id', 'id']);
        });

        Schema::create('lab_trial_says', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('trial_id');
            $table->uuid('test_id');
            $table->string('code', 40);
            $table->text('values')->comment('Locked');
            $table->string('way', 5)->comment('typed or file');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'trial_id'])->references(['centre_id', 'id'])->on('lab_trials');
            $table->index(['centre_id', 'trial_id', 'id']);
        });

        Schema::create('lab_trial_rows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('trial_id');
            $table->uuid('test_id');
            $table->string('code', 40);
            $table->uuid('work_id')->nullable();
            $table->unsignedBigInteger('say_id')->nullable()->comment('What the other system says now');
            $table->uuid('result_id')->nullable()->comment('What ours says now');
            $table->string('state', 7)->comment('ours, theirs, same, round, within or differs');
            $table->boolean('care')->default(false)->comment('Could change what is done for the patient');
            $table->string('reason', 10)->nullable()->comment('Null: nobody has said why');
            $table->boolean('open')->default(false)->comment('Somebody still has to do something');
            $table->jsonb('offs')->default('{}')->comment('For each value how far it is off. No value stands here');
            $table->string('print', 64)->comment('Of the test on the day when it was compared');
            $table->date('day');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'trial_id', 'code', 'test_id']);
            $table->index(['centre_id', 'work_id']);
            $table->foreign(['centre_id', 'trial_id'])->references(['centre_id', 'id'])->on('lab_trials');
        });

        Schema::create('lab_trial_answers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('row_id');
            $table->string('state', 7);
            $table->boolean('care');
            $table->string('reason', 10)->comment('Why the two are different');
            $table->text('words')->nullable()->comment('Locked');
            $table->unsignedBigInteger('say_id')->nullable();
            $table->uuid('result_id')->nullable();
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'row_id'])->references(['centre_id', 'id'])->on('lab_trial_rows');
            $table->index(['centre_id', 'row_id', 'id']);
        });

        Schema::create('lab_trial_signs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('trial_id');
            $table->uuid('test_id');
            $table->string('kind', 7)->comment('quality or doctor');
            $table->string('print', 64)->comment('Of the test as it was: values, ranges, machine and method');
            $table->unsignedInteger('many')->comment('Results that were compared');
            $table->boolean('again')->default(false)->comment('After a change, when the other system was switched off already');
            $table->text('words')->nullable()->comment('Locked');
            $table->string('name', 120);
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'trial_id'])->references(['centre_id', 'id'])->on('lab_trials');
            $table->index(['centre_id', 'trial_id', 'test_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on lab_trial_limits, lab_trial_says, lab_trial_answers, lab_trial_signs from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
