<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The first real bills of stays: a list, two names, a second look, why a bill waits, and a day that somebody closes. */
return new class extends Migration
{
    private const array TABLES = ['money_plans', 'money_ticks', 'money_signs', 'money_begins', 'bill_waits', 'bill_looks', 'money_reads', 'money_days'];

    public function up(): void
    {
        $line = function (string $name, Closure $more): void {
            Schema::create($name, function (Blueprint $table) use ($more, $name): void {
                $table->bigIncrements('id');
                $table->uuid('centre_id');
                $table->uuid('made_by');
                $table->timestampTz('created_at', 6);
                $table->index(['centre_id', 'id'], "{$name}_line");
                $more($table);
            });
        };
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
        $line('money_plans', function (Blueprint $table): void {
            $table->text('lines')->comment('Locked. What has to be ready, in the words of the hospital');
            $table->unsignedSmallInteger('looks')->comment('So many first bills need a second person');
        });
        $line('money_ticks', function (Blueprint $table): void {
            $table->string('ready', 20);
            $table->boolean('done');
        });
        $line('money_signs', function (Blueprint $table): void {
            $table->string('print', 64)->comment('Of what this person saw');
            $table->text('words')->comment('Locked');
            $table->string('name', 120);
            $table->unique(['centre_id', 'print', 'made_by']);
        });
        $line('money_begins', fn (Blueprint $table) => $table->string('print', 64));
        $line('bill_waits', function (Blueprint $table) use ($to): void {
            $table->uuid('stay_id');
            $table->text('why')->comment('Locked');
            $table->uuid('who')->nullable()->comment('Who can help');
            $table->date('until_on')->nullable()->comment('When somebody looks again');
            $to($table, 'stay_id', 'stays');
        });
        $line('bill_looks', function (Blueprint $table) use ($to): void {
            $table->uuid('final_id');
            $table->boolean('fine');
            $table->text('words')->nullable()->comment('Locked');
            $to($table, 'final_id', 'stay_finals');
        });
        $line('money_reads', function (Blueprint $table): void {
            $table->date('day');
            $table->string('way', 8)->comment('card or bank');
            $table->bigInteger('cents')->comment('Read from the card machine or the bank, before ours was shown');
        });
        $line('money_days', function (Blueprint $table): void {
            $table->date('day');
            $table->string('print', 64)->comment('Of all numbers of this day');
            $table->bigInteger('off_cents')->comment('All differences together, without sign');
            $table->text('why')->nullable()->comment('Locked. Needed when something is different');
            $table->boolean('agrees')->comment('False: one person says why. True: the day is closed');
        });
        $separation = app(CentreSeparation::class);

        foreach (self::TABLES as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
        }

        DB::statement('create index money_reads_day on money_reads (centre_id, day, way, id)');
        DB::statement('create index money_days_day on money_days (centre_id, day, id)');
        DB::statement('create index bill_waits_stay on bill_waits (centre_id, stay_id, id)');
        DB::statement('create index bill_looks_final on bill_looks (centre_id, final_id, id)');
        DB::unprepared(<<<'SQL'
            create function money_two_people() returns trigger language plpgsql as $$
            declare one uuid; many int;
            begin
                if tg_table_name = 'bill_looks' then
                    select made_by into one from stay_finals where centre_id = new.centre_id and id = new.final_id;
                    if one = new.made_by then raise exception 'Whoever wrote the bill does not look at it alone'; end if;
                elsif tg_table_name = 'money_begins' then
                    select count(distinct made_by) into many from money_signs where centre_id = new.centre_id and print = new.print;
                    if many < 2 then raise exception 'Two people have to sign first'; end if;
                elsif new.agrees and new.off_cents <> 0 then
                    select count(*) into many from money_days where centre_id = new.centre_id and day = new.day and print = new.print and not agrees and made_by <> new.made_by;
                    if many = 0 then raise exception 'A difference needs two people'; end if;
                end if;
                return new;
            end $$;
            create trigger bill_looks_two before insert on bill_looks for each row execute function money_two_people();
            create trigger money_begins_two before insert on money_begins for each row execute function money_two_people();
            create trigger money_days_two before insert on money_days for each row execute function money_two_people();
            SQL);
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        DB::statement('drop function if exists money_two_people()');
    }
};
