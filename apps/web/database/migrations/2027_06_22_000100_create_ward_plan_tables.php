<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ward by ward: a day for each, what has to be ready, champions, questions, two signatures, and who said that it begins. */
return new class extends Migration
{
    private const array TABLES = ['ward_ready_lists', 'ward_ready_ticks', 'ward_dates', 'ward_champions', 'ward_questions', 'ward_plan_signs', 'ward_lives'];

    public function up(): void
    {
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
        $line = function (string $name, Closure $more) use ($to): void {
            Schema::create($name, function (Blueprint $table) use ($more, $to, $name): void {
                $table->bigIncrements('id');
                $table->uuid('centre_id');
                $table->uuid('made_by');
                $table->timestampTz('created_at', 6);

                if ($name !== 'ward_ready_lists') {
                    $table->uuid('ward_id');
                    $table->index(['centre_id', 'ward_id', 'id']);
                    $to($table, 'ward_id', 'wards');
                }

                $more($table);
            });
        };
        $line('ward_ready_lists', fn (Blueprint $table) => $table->text('lines')->comment('Locked. The same list for every ward, in the words of the hospital'));
        $line('ward_ready_ticks', function (Blueprint $table): void {
            $table->string('ready', 20);
            $table->boolean('done');
        });
        $line('ward_dates', function (Blueprint $table): void {
            $table->date('goes_on')->nullable()->comment('Null: no day any more');
            $table->uuid('doctor_id')->nullable()->comment('Signs for the doctors');
            $table->uuid('nurse_id')->nullable()->comment('Signs for the nurses');
            $table->text('why')->nullable()->comment('Locked. Why the day has moved');
            $table->uuid('key');
            $table->unique(['centre_id', 'key']);
        });
        $line('ward_plan_signs', function (Blueprint $table): void {
            $table->string('kind', 6)->comment('doctor or nurse');
            $table->string('print', 64)->comment('Of what this person saw');
            $table->text('words')->comment('Locked');
            $table->string('name', 120);
        });
        $line('ward_lives', function (Blueprint $table): void {
            $table->boolean('live')->comment('False: the ward went back to its old way');
            $table->text('why')->nullable()->comment('Locked');
        });
        Schema::create('ward_champions', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('ward_id');
            $table->uuid('shift_id');
            $table->uuid('staff_member_id');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('agreed_at', 6)->nullable()->comment('Said yes. Nobody is a champion without it');
            $table->timestampTz('off_at', 6)->nullable();
            $table->uuid('off_by')->nullable();
            $table->index(['centre_id', 'ward_id']);
            $to($table, 'ward_id', 'wards');
            $to($table, 'shift_id', 'ward_shifts');
        });
        Schema::create('ward_questions', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('ward_id');
            $table->text('words')->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->text('answer')->nullable()->comment('Locked. All wards can read it');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at', 6)->nullable();
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'created_at']);
            $to($table, 'ward_id', 'wards');
        });
        $separation = app(CentreSeparation::class);

        foreach (self::TABLES as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
        }

        DB::statement('grant update (agreed_at, off_at, off_by) on ward_champions to bwm_app');
        DB::statement('grant update (answer, answered_by, answered_at) on ward_questions to bwm_app');
        DB::statement('create unique index ward_champions_once on ward_champions (centre_id, ward_id, shift_id, staff_member_id) where off_at is null');
        DB::statement('alter table ward_dates add constraint ward_date_two_leads check (goes_on is null or (doctor_id is not null and nurse_id is not null and doctor_id <> nurse_id))');
        DB::unprepared(<<<'SQL'
            create function ward_plan_keeps() returns trigger language plpgsql as $$
            declare lead uuid;
            begin
                if tg_table_name = 'ward_questions' then
                    if old.answered_at is not null then raise exception 'An answer stays as it is'; end if;
                else
                    select case new.kind when 'doctor' then doctor_id when 'nurse' then nurse_id end into lead from ward_dates where centre_id = new.centre_id and ward_id = new.ward_id order by id desc limit 1;
                    if lead is distinct from new.made_by then raise exception 'Only the named lead signs'; end if;
                end if;
                return new;
            end $$;
            create trigger ward_questions_keep before update on ward_questions for each row execute function ward_plan_keeps();
            create trigger ward_plan_signs_lead before insert on ward_plan_signs for each row execute function ward_plan_keeps();
            SQL);

        // For HQ: how far a hospital is. No ward by name, no person, no words.
        Schema::create('ward_plan_sums', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->unsignedSmallInteger('wards');
            $table->unsignedSmallInteger('live');
            $table->unsignedSmallInteger('pilot');
            $table->unsignedSmallInteger('dated');
            $table->unsignedSmallInteger('late')->comment('The day has passed, and nobody has begun');
            $table->unsignedSmallInteger('back')->comment('Went back to the old way');
            $table->unsignedSmallInteger('open')->comment('Questions without an answer');
            $table->date('next_on')->nullable();
            $table->timestampTz('counted_at');
        });
        DB::statement('grant select, insert, update, delete on ward_plan_sums to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['ward_plan_sums', ...array_reverse(self::TABLES)]);
        DB::statement('drop function if exists ward_plan_keeps()');
    }
};
