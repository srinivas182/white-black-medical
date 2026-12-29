<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A cupboard of a ward is a place of the shelf. What lies there stays in the one book of the shelf. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'ward_stock_levels' => '', 'ward_stock_counts' => '', 'ward_charge_links' => '', 'ward_stock_uses' => 'undone_at, undone_by, undone_words',
        'ward_stock_trips' => 'received, received_by, received_at, received_words, settled_as, settled_by, settled_at, settled_words',
    ];

    public function up(): void
    {
        Schema::table('shelf_places', function (Blueprint $table): void {
            $table->uuid('ward_id')->nullable()->comment('The cupboard of this ward');
            $table->boolean('locked')->default(false)->comment('Each line needs a second name');
            $table->boolean('way')->default(false)->comment('On the way between shelf and wards');
            $table->boolean('off')->default(false);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });

        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        };
        $at = function (Blueprint $table, string $column, string $on, bool $null = false): void {
            $table->uuid($column)->nullable($null);
            $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
        };

        Schema::create('ward_stock_levels', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'place_id', 'shelf_places');
            $at($table, 'item_id', 'shelf_items');
            $table->unsignedInteger('least')->comment('Below this it is too little. Written by the hospital');
            $table->unsignedInteger('full')->comment('So many lie there after filling up');
            $table->index(['centre_id', 'place_id', 'item_id']);
        });

        Schema::create('ward_stock_trips', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'item_id', 'shelf_items');
            $at($table, 'from_id', 'shelf_places');
            $at($table, 'to_id', 'shelf_places');
            $at($table, 'way_stock_id', 'shelf_stock');
            $table->boolean('back')->comment('From the ward to the shelf');
            $table->unsignedInteger('amount');
            $table->unsignedInteger('received')->nullable();
            $table->uuid('received_by')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->text('received_words')->nullable()->comment('Locked. Why it is less');
            $table->string('settled_as', 5)->nullable()->comment('found or lost');
            $table->uuid('settled_by')->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->text('settled_words')->nullable()->comment('Locked');
            $table->index(['centre_id', 'received_at']);
            $table->index(['centre_id', 'key']);
        });

        Schema::create('ward_stock_uses', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'stay_id', 'stays');
            $at($table, 'patient_id', 'patients');
            $at($table, 'item_id', 'shelf_items');
            $at($table, 'stock_id', 'shelf_stock');
            $table->unsignedBigInteger('move_id')->comment('The line in the book of the shelf');
            $table->unsignedInteger('amount');
            $table->date('day');
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('undone_by')->nullable();
            $table->text('undone_words')->nullable()->comment('Locked');
            $table->unique(['centre_id', 'key', 'stock_id']);
            $table->index(['centre_id', 'stay_id', 'day']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'move_id'])->references(['centre_id', 'id'])->on('shelf_moves')->restrictOnDelete();
        });

        Schema::create('ward_stock_counts', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'place_id', 'shelf_places');
            $table->unsignedInteger('lines');
            $table->unsignedInteger('differences');
            $table->unique(['centre_id', 'key']);
        });

        Schema::create('ward_charge_links', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'item_id', 'shelf_items');
            $at($table, 'stay_item_id', 'stay_items', true);
            $table->index(['centre_id', 'item_id', 'created_at']);
        });
        DB::statement('alter table ward_stock_trips add constraint ward_stock_trips_two_people check (received_by is null or received_by <> made_by), add constraint ward_stock_trips_amounts check (amount > 0 and (received is null or received between 0 and amount))');
        DB::statement('alter table ward_stock_uses add constraint ward_stock_uses_amount check (amount > 0)');
        DB::statement('alter table ward_stock_levels add constraint ward_stock_levels_amounts check (least >= 0 and "full" >= least)');
        DB::statement("comment on column ward_charge_links.stay_item_id is 'Null: the hospital charges nothing for it'");

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table => $changes) {
            $separation->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            $changes === '' || DB::statement("grant update ({$changes}) on {$table} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_keys(self::TABLES));
        Schema::table('shelf_places', function (Blueprint $table): void {
            $table->dropForeign(['centre_id', 'ward_id']);
            $table->dropColumn(['ward_id', 'locked', 'way', 'off']);
        });
    }
};
