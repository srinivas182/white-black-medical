<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The ward nurse: tasks with an hour, who looks after whom, and the warning score of the hospital. */
return new class extends Migration
{
    private const array KEPT = ['ward_task_moves', 'ward_cares', 'ward_scores'];

    private const array TABLES = ['ward_score_rules', ...self::KEPT];

    public function up(): void
    {
        Schema::table('ward_tasks', function (Blueprint $table): void {
            $table->string('kind', 8)->default('task')->comment('task or measure');
            $table->timestampTz('due_at')->nullable()->comment('The hour. Null: no hour, see due');
            $table->unsignedSmallInteger('every')->nullable()->comment('Comes back after so many minutes');
            $table->index(['centre_id', 'done_at']);
        });

        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        };

        Schema::create('ward_task_moves', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('task_id');
            $table->text('words')->comment('Locked. Why it was not possible');
            $table->timestampTz('from_at')->nullable();
            $table->timestampTz('to_at');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'task_id'])->references(['centre_id', 'id'])->on('ward_tasks')->restrictOnDelete();
        });

        Schema::create('ward_cares', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('kind', 5)->comment('take: looks after this person from now on. give: offered to somebody. leave: nobody');
            $table->uuid('nurse_id')->comment('Who wrote it');
            $table->uuid('to_id')->nullable();
            $table->text('words')->nullable()->comment('Locked. What the next one has to know');
            $table->uuid('key');
            $table->unique(['centre_id', 'key']);
        });
        DB::statement("alter table ward_cares add constraint care_kind check (kind in ('take', 'give', 'leave') and (kind = 'give') = (to_id is not null) and to_id is distinct from nurse_id)");

        Schema::create('ward_score_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('replaces_id')->nullable()->comment('The version before this one');
            $table->string('name', 120);
            $table->string('source', 300)->comment('From where the hospital has it');
            $table->unsignedSmallInteger('from_age');
            $table->unsignedSmallInteger('to_age')->nullable()->comment('Up to and with this age. Null: no end');
            $table->boolean('pregnant')->comment('Only for people who are pregnant');
            $table->jsonb('parts')->comment('Points for each value. Written by the hospital');
            $table->jsonb('steps')->comment('What follows from which score. Written by the hospital');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->string('signed_as', 200)->nullable()->comment('In which duty');
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('ward_score_rules')->restrictOnDelete();
        });
        DB::statement('alter table ward_score_rules add constraint score_has_a_second_person check ((signed_by is null) = (signed_at is null) and (signed_by is null) = (signed_as is null) and signed_by is distinct from made_by and (to_age is null or to_age >= from_age))');
        // What was signed stays as it was signed.
        DB::statement(<<<'SQL'
            create function ward_score_rule_stays() returns trigger language plpgsql as $$
            begin
                if old.signed_at is not null and (row(new.name, new.source, new.from_age, new.to_age, new.pregnant, new.parts, new.steps, new.made_by, new.signed_by, new.signed_as, new.signed_at) is distinct from row(old.name, old.source, old.from_age, old.to_age, old.pregnant, old.parts, old.steps, old.made_by, old.signed_by, old.signed_as, old.signed_at) or (old.off_at is not null and new.off_at is distinct from old.off_at)) then
                    raise exception 'A signed rule cannot be changed. Write a new version.';
                end if;
                return new;
            end $$
            SQL);
        DB::statement('create trigger ward_score_rule_stays before update on ward_score_rules for each row execute function ward_score_rule_stays()');

        Schema::create('ward_scores', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('vitals_id');
            $table->uuid('rule_id');
            $table->text('result')->comment('Locked. The sum, the points of each value, and which step follows');
            $table->unique(['centre_id', 'vitals_id']);
            $table->foreign(['centre_id', 'rule_id'])->references(['centre_id', 'id'])->on('ward_score_rules')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        foreach (self::KEPT as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        DB::statement('drop function if exists ward_score_rule_stays()');
        Schema::table('ward_tasks', fn (Blueprint $table) => $table->dropColumn(['kind', 'due_at', 'every']));
    }
};
