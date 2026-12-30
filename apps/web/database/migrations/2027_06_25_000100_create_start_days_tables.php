<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Theatre and emergency begin: what has to be ready, a day, two signatures, who helps on site, and the talk of each day. */
return new class extends Migration
{
    private const array TABLES = ['start_lists', 'start_ticks', 'start_dates', 'start_signs', 'start_lives', 'start_helps', 'start_talks', 'start_points'];

    public function up(): void
    {
        $line = function (string $name, bool $counted, Closure $more): void {
            Schema::create($name, function (Blueprint $table) use ($more, $counted, $name): void {
                $counted ? $table->bigIncrements('id') : $table->uuid('id')->primary();
                $table->uuid('centre_id');
                $table->string('department', 9)->comment('theatre or emergency');
                $table->uuid('made_by');
                $table->timestampTz('created_at', 6);
                $table->index(['centre_id', 'department', 'id'], "{$name}_of");
                $more($table);
            });
        };
        $line('start_lists', true, fn (Blueprint $table) => $table->text('lines')->comment('Locked. In the words of the hospital'));
        $line('start_ticks', true, function (Blueprint $table): void {
            $table->string('ready', 20);
            $table->boolean('done');
        });
        $line('start_dates', true, function (Blueprint $table): void {
            $table->date('goes_on')->nullable()->comment('Null: no day any more');
            $table->uuid('doctor_id')->nullable();
            $table->uuid('nurse_id')->nullable();
            $table->text('why')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->unique(['centre_id', 'key']);
        });
        $line('start_signs', true, function (Blueprint $table): void {
            $table->string('kind', 6)->comment('doctor or nurse');
            $table->string('print', 64)->comment('Of what this person saw');
            $table->text('words')->comment('Locked');
            $table->string('name', 120);
        });
        $line('start_lives', true, function (Blueprint $table): void {
            $table->string('state', 4)->comment('live: it began. over: the first days are over. back: the old way again');
            $table->text('why')->nullable()->comment('Locked');
        });
        $line('start_helps', false, function (Blueprint $table): void {
            $table->date('day');
            $table->unsignedSmallInteger('from_minute');
            $table->unsignedSmallInteger('until_minute');
            $table->text('who')->comment('Locked. Of the hospital, or from outside');
            $table->timestampTz('off_at', 6)->nullable();
        });
        $line('start_talks', false, function (Blueprint $table): void {
            $table->date('day');
            $table->text('words')->comment('Locked. Without a patient');
            $table->unique(['centre_id', 'id']);
        });
        $line('start_points', false, function (Blueprint $table): void {
            $table->uuid('talk_id');
            $table->boolean('serious')->comment('Somebody could be harmed');
            $table->text('words')->comment('Locked');
            $table->timestampTz('done_at', 6)->nullable();
            $table->uuid('done_by')->nullable();
            $table->text('done_words')->nullable()->comment('Locked');
            $table->foreign(['centre_id', 'talk_id'])->references(['centre_id', 'id'])->on('start_talks')->restrictOnDelete();
        });
        $separation = app(CentreSeparation::class);

        foreach (self::TABLES as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            DB::statement("alter table {$name} add constraint {$name}_department check (department in ('theatre', 'emergency'))");
        }

        DB::statement('grant update (off_at) on start_helps to bwm_app');
        DB::statement('grant update (done_at, done_by, done_words) on start_points to bwm_app');
        DB::statement("alter table start_lives add constraint start_life_state check (state in ('live', 'over', 'back'))");
        DB::statement('alter table start_dates add constraint start_date_two_leads check (goes_on is null or (doctor_id is not null and nurse_id is not null and doctor_id <> nurse_id))');
        DB::statement('alter table start_helps add constraint start_help_fits check (from_minute < until_minute and until_minute <= 1440)');
        DB::unprepared(<<<'SQL'
            create function start_days_keep() returns trigger language plpgsql as $$
            declare lead uuid;
            begin
                if tg_table_name = 'start_points' then
                    if old.done_at is not null then raise exception 'What was done stays as it is'; end if;
                else
                    select case new.kind when 'doctor' then doctor_id when 'nurse' then nurse_id end into lead from start_dates where centre_id = new.centre_id and department = new.department order by id desc limit 1;
                    if lead is distinct from new.made_by then raise exception 'Only the named lead signs'; end if;
                end if;
                return new;
            end $$;
            create trigger start_points_keep before update on start_points for each row execute function start_days_keep();
            create trigger start_signs_lead before insert on start_signs for each row execute function start_days_keep();
            SQL);

        // For HQ: how far it is. No person, no words.
        Schema::create('start_sums', function (Blueprint $table): void {
            $table->uuid('for_centre_id');
            $table->string('department', 9);
            $table->string('state', 4)->comment('none, date, live, over or back');
            $table->date('goes_on')->nullable();
            $table->unsignedSmallInteger('open')->comment('Points of the talks that are open');
            $table->unsignedSmallInteger('serious')->comment('Of these: somebody could be harmed');
            $table->timestampTz('counted_at');
            $table->primary(['for_centre_id', 'department']);
        });
        DB::statement('grant select, insert, update, delete on start_sums to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['start_sums', ...array_reverse(self::TABLES)]);
        DB::statement('drop function if exists start_days_keep()');
    }
};
