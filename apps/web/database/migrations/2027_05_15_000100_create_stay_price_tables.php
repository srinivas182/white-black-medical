<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a stay is made of, what it costs for whom, and how an estimate was made. */
return new class extends Migration
{
    private const array KEPT = ['stay_deposit_rules', 'stay_estimates'];

    private const array TABLES = ['stay_items', 'stay_lists', 'stay_list_prices', 'stay_bills', ...self::KEPT];

    public function up(): void
    {
        $start = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('stay_items', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->string('name', 100)->comment('Never changed: old lists show it');
            $table->string('unit', 8)->comment('night, day, minute or once');
            $table->uuid('ward_id')->nullable()->comment('Belongs to this ward, so it is proposed for it');
            $table->boolean('active')->default(true);
            $table->uuid('made_by');
            $table->timestampsTz();
            $to($table, 'ward_id', 'wards');
        });
        DB::statement('create unique index stay_items_one_name on stay_items (centre_id, lower(name)) where active');

        Schema::create('stay_lists', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('scheme', 80)->nullable()->comment('Null: for people who pay themselves');
            $table->string('plan', 80)->nullable()->comment('Null: every plan of this medical aid');
            $table->date('starts_on');
            $table->string('state', 8)->default('draft')->comment('draft, waiting, agreed or dropped');
            $table->uuid('from_id')->nullable()->comment('Made from this list');
            $table->uuid('made_by');
            $table->uuid('sent_by')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->uuid('agreed_by')->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->string('back_words', 200)->nullable()->comment('Why it went back');
            $table->timestampsTz();
            $table->index(['centre_id', 'state', 'starts_on']);
        });
        DB::statement("alter table stay_lists add constraint stay_list_two_people check (state <> 'agreed' or (agreed_by is not null and sent_by is not null and agreed_by <> sent_by and agreed_by <> made_by))");
        DB::statement('alter table stay_lists add constraint stay_list_plan_of_scheme check (plan is null or scheme is not null)');

        Schema::create('stay_list_prices', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('list_id');
            $table->uuid('item_id');
            $table->unsignedInteger('cents');
            $table->unique(['centre_id', 'list_id', 'item_id']);
            $to($table, 'list_id', 'stay_lists');
            $to($table, 'item_id', 'stay_items');
        });

        Schema::create('stay_deposit_rules', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->string('who', 4)->comment('own or aid');
            $table->string('way', 5)->comment('none, part or fixed');
            $table->unsignedSmallInteger('percent')->nullable()->comment('Of what the patient pays at most');
            $table->unsignedInteger('cents')->nullable();
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'who']);
        });
        DB::statement("alter table stay_deposit_rules add constraint stay_deposit_rule_fits check ((way = 'none') or (way = 'part' and percent between 1 and 100) or (way = 'fixed' and cents > 0))");

        Schema::create('stay_estimates', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('plan_id');
            $table->uuid('list_id');
            $table->unsignedBigInteger('cost_id')->comment('What the patient was told');
            $table->text('lines')->comment('Locked: names, how many and prices as they were');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'plan_id']);
            $to($table, 'plan_id', 'stay_plans');
            $to($table, 'list_id', 'stay_lists');
        });

        Schema::create('stay_bills', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('plan_id');
            $table->uuid('bill_id');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'bill_id']);
            $to($table, 'plan_id', 'stay_plans');
            $to($table, 'bill_id', 'bills');
        });

        // The program checks it too. But a price that was agreed is what somebody was told, so the database guards it.
        DB::unprepared(<<<'SQL'
            create function stay_list_is_fixed() returns trigger language plpgsql as $$
            begin
                if old.state in ('agreed', 'dropped') then raise exception 'an agreed price list cannot change'; end if;
                return new;
            end $$;
            create trigger stay_list_is_fixed before update on stay_lists for each row execute function stay_list_is_fixed();
            create function stay_price_is_fixed() returns trigger language plpgsql as $$
            begin
                if exists (select 1 from stay_lists where id = case when tg_op = 'DELETE' then old.list_id else new.list_id end and state <> 'draft') then raise exception 'prices change only in a draft'; end if;
                return case when tg_op = 'DELETE' then old else new end;
            end $$;
            create trigger stay_price_is_fixed before insert or update or delete on stay_list_prices for each row execute function stay_price_is_fixed();
            SQL);

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            // A line of a draft and a wrong bill can go away again.
            in_array($table, ['stay_list_prices', 'stay_bills'], true) || DB::statement("revoke delete on {$table} from bwm_app");
            DB::statement("revoke truncate on {$table} from bwm_app");
        }

        foreach (self::KEPT as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }

        // A price moves to no other list.
        DB::statement('revoke update on stay_list_prices from bwm_app');
        DB::statement('grant update (cents) on stay_list_prices to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['stay_bills', 'stay_estimates', 'stay_deposit_rules', 'stay_list_prices', 'stay_lists', 'stay_items']);
        DB::statement('drop function if exists stay_price_is_fixed()');
        DB::statement('drop function if exists stay_list_is_fixed()');
    }
};
