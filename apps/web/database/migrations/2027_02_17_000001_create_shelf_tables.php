<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['shelf_items', 'shelf_places', 'shelf_stock', 'shelf_moves', 'shelf_names', 'shelf_gives', 'shelf_pulls', 'shelf_pull_people', 'shelf_skips'];

    public function up(): void
    {
        // What a centre keeps: medicines and supplies. In its own words, no list of medicines comes from us.
        Schema::create('shelf_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 120);
            $table->string('strength', 60)->default('');
            $table->string('unit', 20);
            $table->char('schedule', 1)->nullable()->comment('Null: not a medicine');
            $table->boolean('book')->default(false)->comment('Stands in the book for controlled medicines');
            $table->uuid('product_id')->nullable()->index()->comment('The same thing in our store');
            $table->string('code', 14)->nullable()->comment('The number in the barcode');
            $table->unsignedInteger('least')->default(0)->comment('Below this it is too little');
            $table->boolean('off')->default(false);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'name']);
        });

        Schema::create('shelf_places', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 60);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'name']);
        });

        // How many of one batch lie at one place.
        Schema::create('shelf_stock', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('item_id');
            $table->uuid('place_id');
            $table->string('batch', 40)->default('');
            $table->string('batch_plain', 40)->default('');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('count')->default(0);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'item_id', 'place_id', 'batch_plain']);
            $table->foreign(['centre_id', 'item_id'])->references(['centre_id', 'id'])->on('shelf_items')->restrictOnDelete();
            $table->foreign(['centre_id', 'place_id'])->references(['centre_id', 'id'])->on('shelf_places')->restrictOnDelete();
        });
        DB::statement('alter table shelf_stock add constraint never_below_zero check (count >= 0)');

        // Every change. Only added to: this is also the book for controlled medicines.
        Schema::create('shelf_moves', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('item_id');
            $table->uuid('stock_id');
            $table->string('kind', 6);
            $table->integer('amount');
            $table->unsignedInteger('balance')->comment('Of this item in the whole centre, after this line');
            $table->text('words')->nullable()->comment('Locked: from whom, or why');
            $table->uuid('patient_id')->nullable();
            $table->uuid('prescription_id')->nullable();
            $table->uuid('treatment_id')->nullable();
            $table->uuid('order_line_id')->nullable();
            $table->uuid('staff_member_id');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key', 'stock_id']);
            $table->index(['centre_id', 'item_id', 'id']);
            $table->index(['centre_id', 'created_at']);
            $table->index(['centre_id', 'treatment_id']);
            $table->index(['centre_id', 'order_line_id']);
            $table->foreign(['centre_id', 'stock_id'])->references(['centre_id', 'id'])->on('shelf_stock')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // The second name next to a line of the book.
        Schema::create('shelf_names', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->unsignedBigInteger('move_id');
            $table->uuid('staff_member_id');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'move_id']);
            $table->foreign(['centre_id', 'move_id'])->references(['centre_id', 'id'])->on('shelf_moves')->restrictOnDelete();
        });

        // Medicine that somebody prepared for a patient, and somebody looks at again.
        Schema::create('shelf_gives', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('prescription_id');
            $table->unsignedSmallInteger('line');
            $table->uuid('item_id');
            $table->unsignedInteger('amount');
            $table->string('state', 8)->default('ready')->comment('ready, done or stopped');
            $table->jsonb('picks')->comment('Which batches: stock and amount');
            $table->uuid('prepared_by');
            $table->uuid('checked_by')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->text('alone')->nullable()->comment('Locked: why nobody else looked');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'prescription_id']);
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions')->restrictOnDelete();
            $table->foreign(['centre_id', 'item_id'])->references(['centre_id', 'id'])->on('shelf_items')->restrictOnDelete();
        });

        // A batch that nobody may get any more.
        Schema::create('shelf_pulls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->uuid('item_id');
            $table->string('batch', 40)->nullable()->comment('Null: all batches');
            $table->string('batch_plain', 40)->default('');
            $table->text('why')->comment('Locked');
            $table->uuid('notice_id')->nullable()->comment('The vendor called it back');
            $table->uuid('started_by')->nullable()->comment('Null: by itself, after a notice');
            $table->timestampTz('told_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'item_id']);
            $table->foreign(['centre_id', 'item_id'])->references(['centre_id', 'id'])->on('shelf_items')->restrictOnDelete();
        });

        Schema::create('shelf_pull_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('pull_id');
            $table->uuid('patient_id');
            $table->unsignedInteger('amount');
            $table->date('day')->comment('The last time');
            $table->boolean('sure')->default(true)->comment('False: only the batch number fits, typed by hand');
            $table->string('state', 6)->default('found')->comment('found, sent or call');
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('reached_at')->nullable();
            $table->uuid('reached_by')->nullable();
            $table->text('note')->nullable()->comment('Locked');
            $table->timestampsTz();
            $table->unique(['centre_id', 'pull_id', 'patient_id']);
            $table->foreign(['centre_id', 'pull_id'])->references(['centre_id', 'id'])->on('shelf_pulls')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Things from the store that do not go on the shelf, such as a chair.
        Schema::create('shelf_skips', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('order_line_id');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'order_line_id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke update, delete, truncate on shelf_moves, shelf_names from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
