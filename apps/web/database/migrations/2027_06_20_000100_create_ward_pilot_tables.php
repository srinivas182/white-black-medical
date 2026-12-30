<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One ward beside the system of before: what has to be ready, a talk each day, charts compared line by line, and two signatures. */
return new class extends Migration
{
    private const array TABLES = ['ward_pilots', 'pilot_ticks', 'pilot_talks', 'pilot_charts', 'pilot_answers', 'pilot_signs'];

    public function up(): void
    {
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('ward_pilots', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('ward_id');
            $table->string('system', 80)->comment('Name of the old system. It leads');
            $table->date('from_on');
            $table->date('to_on');
            $table->unsignedSmallInteger('least')->comment('So many charts, as the hospital wants it');
            $table->unsignedSmallInteger('minutes')->comment('So many minutes may lie between the two, as the hospital wants it');
            $table->text('ready')->comment('Locked. What has to be ready, in the words of the hospital');
            $table->text('words')->comment('Locked. Who decided these numbers');
            $table->uuid('doctor_id')->comment('Lead of the doctors');
            $table->uuid('nurse_id')->comment('Lead of the nurses');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('begun_at', 6)->nullable();
            $table->uuid('begun_by')->nullable();
            $table->timestampTz('stopped_at', 6)->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->text('why')->nullable()->comment('Locked');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $to($table, 'ward_id', 'wards');
        });
        Schema::create('pilot_ticks', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('pilot_id');
            $table->string('ready', 20)->comment('Key of the line');
            $table->boolean('done');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'pilot_id', 'id']);
            $to($table, 'pilot_id', 'ward_pilots');
        });
        Schema::create('pilot_talks', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('pilot_id');
            $table->date('day');
            $table->jsonb('people');
            $table->text('points')->comment('Locked. What was said, never by whom');
            $table->string('go', 5)->comment('on or pause: decided by a person');
            $table->text('words')->nullable()->comment('Locked. Why it is paused');
            $table->unsignedSmallInteger('seconds');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'pilot_id', 'created_at']);
            $to($table, 'pilot_id', 'ward_pilots');
        });
        Schema::create('pilot_charts', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('pilot_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->date('day');
            $table->boolean('picked')->comment('A person chose the patient, and not the program');
            $table->text('theirs')->comment('Locked. Typed from the old system, without seeing ours');
            $table->text('ours')->comment('Locked. What stood here at that moment');
            $table->unsignedSmallInteger('minutes')->comment('What was allowed on that day');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'pilot_id', 'created_at']);
            $to($table, 'pilot_id', 'ward_pilots');
            $to($table, 'stay_id', 'stays');
        });
        Schema::create('pilot_answers', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('chart_id');
            $table->unsignedSmallInteger('line');
            $table->string('reason', 10);
            $table->boolean('care')->comment('Could have harmed');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'chart_id', 'id']);
            $to($table, 'chart_id', 'pilot_charts');
        });
        Schema::create('pilot_signs', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('pilot_id');
            $table->string('kind', 6)->comment('doctor or nurse');
            $table->string('print', 64)->comment('Of the numbers that this person saw');
            $table->unsignedInteger('charts');
            $table->text('words')->comment('Locked');
            $table->string('name', 120);
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'pilot_id', 'id']);
            $to($table, 'pilot_id', 'ward_pilots');
        });
        $separation = app(CentreSeparation::class);

        foreach (self::TABLES as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
        }

        DB::statement('grant update (to_on, begun_at, begun_by, stopped_at, stopped_by, why) on ward_pilots to bwm_app');
        DB::statement('create unique index ward_pilots_one_on on ward_pilots (centre_id, ward_id) where stopped_at is null');
        DB::statement('alter table ward_pilots add constraint ward_pilot_two_leads check (doctor_id <> nurse_id)');
        Schema::table('quality_tasks', function (Blueprint $table) use ($to): void {
            $table->uuid('pilot_id')->nullable()->comment('Found while a ward worked in two systems');
            $table->index(['centre_id', 'pilot_id']);
            $to($table, 'pilot_id', 'ward_pilots');
        });
        DB::unprepared(<<<'SQL'
            create function pilot_two_people() returns trigger language plpgsql as $$
            declare one uuid;
            begin
                if tg_table_name = 'pilot_answers' then
                    select made_by into one from pilot_charts where centre_id = new.centre_id and id = new.chart_id;
                    if one = new.made_by then raise exception 'Whoever typed the chart does not say why it is different'; end if;
                else
                    select case new.kind when 'doctor' then doctor_id when 'nurse' then nurse_id end into one from ward_pilots where centre_id = new.centre_id and id = new.pilot_id;
                    if one is distinct from new.made_by then raise exception 'Only the lead signs'; end if;
                end if;
                return new;
            end $$;
            create trigger pilot_answers_two before insert on pilot_answers for each row execute function pilot_two_people();
            create trigger pilot_signs_two before insert on pilot_signs for each row execute function pilot_two_people();
            SQL);
    }

    public function down(): void
    {
        Schema::table('quality_tasks', function (Blueprint $table): void {
            $table->dropForeign(['centre_id', 'pilot_id']);
            $table->dropColumn('pilot_id');
        });
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        DB::statement('drop function if exists pilot_two_people()');
    }
};
