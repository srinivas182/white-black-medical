<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plans for a failure, practices with a clock, and calls of a hospital to the support at any hour. */
return new class extends Migration
{
    private const array TABLES = ['fail_plans', 'fail_practices', 'fail_marks'];

    public function up(): void
    {
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('fail_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 10);
            $table->text('steps')->comment('Locked. What, who, and minutes if the hospital wrote some');
            $table->unsignedSmallInteger('days')->comment('Practise again after so many days. The hospital writes it');
            $table->text('words')->comment('Locked. Who decided it');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->string('state', 6)->default('waits')->comment('waits, agreed or no');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at', 6)->nullable();
            $table->text('no_words')->nullable()->comment('Locked');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'kind', 'created_at']);
        });
        Schema::create('fail_practices', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->string('places', 120);
            $table->jsonb('people')->comment('Who took part');
            $table->uuid('key');
            $table->uuid('made_by')->comment('Leads it');
            $table->timestampTz('created_at', 6)->comment('The clock starts');
            $table->timestampTz('ended_at', 6)->nullable();
            $table->uuid('ended_by')->nullable();
            $table->boolean('stopped')->default(false)->comment('Something real came between');
            $table->text('words')->nullable()->comment('Locked. What was learned, or why it was stopped');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'created_at']);
            $to($table, 'plan_id', 'fail_plans');
        });
        Schema::create('fail_marks', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('practice_id');
            $table->string('step', 20);
            $table->string('state', 7)->comment('done, missing or open: the newest line counts');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'practice_id', 'id']);
            $to($table, 'practice_id', 'fail_practices');
        });
        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        Schema::table('quality_tasks', function (Blueprint $table) use ($to): void {
            $table->uuid('practice_id')->nullable()->comment('Did not work while a failure was practised');
            $table->index(['centre_id', 'practice_id']);
            $to($table, 'practice_id', 'fail_practices');
        });
        // One practice at a time, and nobody agrees the own plan.
        DB::statement('create unique index fail_practices_one_on on fail_practices (centre_id) where ended_at is null');
        DB::statement('alter table fail_plans add constraint fail_plan_two_people check (answered_by is null or state = \'no\' or answered_by <> made_by)');
        DB::statement("alter table fail_plans add constraint fail_plan_answer check ((state = 'waits') = (answered_by is null))");

        // Outside the centres, because the support reads it. Nothing about a patient may stand here.
        Schema::create('night_calls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('for_centre_id')->index();
            $table->foreignUuid('alarm_id')->unique()->constrained('alarms')->restrictOnDelete();
            $table->uuid('practice_id')->nullable()->index()->comment('Only practised');
            $table->text('name')->comment('Locked. Who called');
            $table->text('phone')->comment('Locked. Where to call back');
            $table->text('words')->comment('Locked');
            $table->uuid('key')->unique();
            $table->timestampTz('back_at', 6)->nullable()->comment('The hospital says that somebody called back');
            $table->timestampTz('created_at', 6)->index();
        });

        foreach (['fail_plans' => 'state, answered_by, answered_at, no_words', 'fail_practices' => 'ended_at, ended_by, stopped, words', 'night_calls' => 'back_at'] as $table => $columns) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            DB::statement("grant update ({$columns}) on {$table} to bwm_app");
        }

        DB::statement('revoke update, delete, truncate on fail_marks from bwm_app');
        DB::unprepared(<<<'SQL'
            create function fail_line_is_over() returns trigger language plpgsql as $$
            begin
                if tg_table_name = 'fail_plans' then
                    if old.answered_by is not null then raise exception 'This plan is answered already'; end if;
                elsif tg_table_name = 'fail_practices' then
                    if old.ended_at is not null then raise exception 'This practice is over'; end if;
                elsif old.back_at is not null then
                    raise exception 'This is written down already';
                end if;
                return new;
            end $$;
            create trigger fail_plans_once before update on fail_plans for each row execute function fail_line_is_over();
            create trigger fail_practices_once before update on fail_practices for each row execute function fail_line_is_over();
            create trigger night_calls_once before update on night_calls for each row execute function fail_line_is_over();
            SQL);
    }

    public function down(): void
    {
        Schema::table('quality_tasks', function (Blueprint $table): void {
            $table->dropForeign(['centre_id', 'practice_id']);
            $table->dropColumn('practice_id');
        });
        array_map(Schema::dropIfExists(...), ['night_calls', ...array_reverse(self::TABLES)]);
        DB::statement('drop function if exists fail_line_is_over()');
    }
};
