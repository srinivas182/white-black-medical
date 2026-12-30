<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The bill of a stay in the system of before, why the two are different, and the repair of a price that was typed wrong. */
return new class extends Migration
{
    private const array TABLES = ['bill_sides', 'bill_side_reasons', 'bill_names', 'price_fixes'];

    public function up(): void
    {
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('bill_sides', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->text('lines')->comment('Locked: words, how many, amount, and which of our things it is');
            $table->bigInteger('total_cents');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $to($table, 'stay_id', 'stays');
        });
        Schema::create('bill_side_reasons', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->string('print', 64)->comment('What both said when somebody gave this reason. When one says something else, it does not count any more');
            $table->string('reason', 8);
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'stay_id', 'id']);
            $to($table, 'stay_id', 'stays');
        });
        Schema::create('bill_names', function (Blueprint $table) use ($to): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->text('words')->comment('Locked. How the other system calls it');
            $table->uuid('item_id')->nullable()->comment('Null: nothing like it here');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'id']);
            $to($table, 'item_id', 'stay_items');
        });
        Schema::create('price_fixes', function (Blueprint $table) use ($to): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('list_id')->comment('The list with the wrong price. It stays as it is');
            $table->uuid('item_id');
            $table->unsignedInteger('from_cents');
            $table->unsignedInteger('cents');
            $table->text('words')->comment('Locked. Where the right price stands');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->string('state', 4)->default('asks')->comment('asks, yes or no');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->text('no_words')->nullable()->comment('Locked');
            $table->uuid('new_list_id')->nullable();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state']);
            $to($table, 'list_id', 'stay_lists');
            $to($table, 'item_id', 'stay_items');
            $to($table, 'new_list_id', 'stay_lists');
        });
        DB::statement("alter table price_fixes add constraint price_fix_whole check (cents <> from_cents and state in ('asks', 'yes', 'no') and (state = 'asks') = (answered_by is null) and (state = 'yes') = (new_list_id is not null) and (state = 'no') = (no_words is not null))");
        DB::statement("alter table price_fixes add constraint price_fix_two_people check (state <> 'yes' or answered_by <> made_by)");
        DB::statement("create unique index price_fix_one_at_a_time on price_fixes (centre_id, list_id, item_id) where state = 'asks'");
        DB::unprepared(<<<'SQL'
            create function price_fix_is_answered() returns trigger language plpgsql as $$
            begin
                if old.state <> 'asks' then raise exception 'this repair has its answer'; end if;
                return new;
            end $$;
            create trigger price_fix_is_answered before update on price_fixes for each row execute function price_fix_is_answered();
            SQL);
        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
        }

        DB::statement('grant update (state, answered_by, answered_at, no_words, new_list_id) on price_fixes to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        DB::statement('drop function if exists price_fix_is_answered()');
    }
};
