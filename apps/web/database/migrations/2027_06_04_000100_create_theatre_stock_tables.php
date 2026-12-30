<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What an operation used: implants by batch, things that were opened, and the time. Tables are only added. */
return new class extends Migration
{
    /** Which columns the program may change. Empty: none. */
    private const array TABLES = [
        'theatre_uses' => 'settled_by, settled_at, settled_words, undone_by, undone_at, undone_words, out_case_id, out_by, out_at, out_words',
        'theatre_times' => '',
        'theatre_time_rules' => '',
    ];

    public function up(): void
    {
        Schema::create('theatre_uses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->uuid('patient_id')->nullable()->comment('Null: nobody knew who it is. Then the case says it later');
            $table->uuid('item_id');
            $table->uuid('stock_id');
            $table->unsignedBigInteger('move_id')->comment('The line in the book of the shelf');
            $table->string('way', 6)->comment('stays in the body, used, or opened and not used');
            $table->unsignedInteger('amount');
            $table->string('serial', 40)->default('');
            $table->text('place')->nullable()->comment('Locked. Where in the body');
            $table->string('brought', 120)->nullable()->comment('Who brought it for this operation. Null: from the own shelf');
            $table->boolean('scanned')->default(false);
            $table->string('stop', 6)->nullable()->comment('pulled or ended: it was used all the same');
            $table->text('over')->nullable()->comment('Locked. Why it was used all the same');
            $table->date('day');
            $table->uuid('made_by');
            $table->uuid('settled_by')->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->string('settled_words', 200)->nullable()->comment('Number of the order or the bill');
            $table->uuid('undone_by')->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->text('undone_words')->nullable()->comment('Locked');
            $table->uuid('out_case_id')->nullable()->comment('The operation in which it was taken out of the body');
            $table->uuid('out_by')->nullable();
            $table->timestampTz('out_at')->nullable();
            $table->text('out_words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'out_case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'item_id'])->references(['centre_id', 'id'])->on('shelf_items')->restrictOnDelete();
            $table->foreign(['centre_id', 'stock_id'])->references(['centre_id', 'id'])->on('shelf_stock')->restrictOnDelete();
            $table->foreign(['centre_id', 'move_id'])->references(['centre_id', 'id'])->on('shelf_moves')->restrictOnDelete();
            $table->index(['centre_id', 'case_id']);
            $table->index(['centre_id', 'item_id']);
            $table->index(['centre_id', 'day']);
        });
        DB::statement("alter table theatre_uses add constraint theatre_uses_amount check (amount > 0), add constraint theatre_uses_stop check ((stop is null) = (over is null)), add constraint theatre_uses_way check (way in ('stays', 'used', 'opened'))");

        Schema::create('theatre_times', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->string('moment', 5)->comment('room, cut, close or out');
            $table->timestampTz('at');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id', 'id']);
        });

        // How the hospital counts its time. The newest line counts. The price itself stands in its price lists.
        Schema::create('theatre_time_rules', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('stay_item_id')->nullable()->comment('Null: time is not charged');
            $table->string('since', 5)->nullable();
            $table->string('till', 5)->nullable();
            $table->unsignedSmallInteger('step')->nullable()->comment('Begun so many minutes count as whole');
            $table->unsignedSmallInteger('least')->nullable();
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_item_id'])->references(['centre_id', 'id'])->on('stay_items')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === '' || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }

        // Between two sides, so it stands outside, like an order. No patient, no operation, no surgeon: only goods and the day.
        Schema::create('used_goods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('use_id')->unique()->comment('Only the hospital can find out what stands behind it');
            $table->uuid('for_centre_id');
            $table->string('centre_name', 160);
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->uuid('product_id');
            $table->string('name', 200);
            $table->string('batch', 40);
            $table->string('serial', 40)->default('');
            $table->unsignedInteger('amount');
            $table->date('day');
            $table->boolean('brought');
            $table->timestampTz('back_at')->nullable()->comment('Written by mistake, the hospital took it back');
            $table->string('seen_by', 120)->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->string('answer', 200)->nullable();
            $table->timestampTz('created_at');
            $table->index(['vendor_id', 'seen_at', 'created_at']);
            $table->index('for_centre_id');
        });
        DB::statement('revoke delete, truncate on used_goods from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('used_goods');
        array_map(Schema::dropIfExists(...), array_keys(self::TABLES));
    }
};
