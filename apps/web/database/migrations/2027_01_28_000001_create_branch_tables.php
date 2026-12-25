<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Branches of a vendor, what lies in them by batch, and orders that move on when nobody answers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_branches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('town', 80);
            $table->string('phone', 30);
            $table->jsonb('places')->default('[]')->comment('Towns it delivers to. We look for them in the address');
            $table->boolean('open')->default(true);
            $table->timestampsTz();
            $table->index('vendor_id');
        });
        DB::statement('create unique index one_branch_name on vendor_branches (vendor_id, lower(name))');

        Schema::table('vendors', fn (Blueprint $table) => $table->unsignedSmallInteger('branch_hours')->default(4)->comment('Working hours that a branch has to answer'));
        Schema::table('vendor_members', fn (Blueprint $table) => $table->foreignUuid('branch_id')->nullable()->comment('Empty: head office')->constrained('vendor_branches')->restrictOnDelete());

        Schema::create('branch_stock', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->string('batch', 60)->default('');
            $table->string('batch_plain', 60)->default('')->comment('Lot 7a and LOT-7A are one box');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('count')->default(0);
            $table->timestampsTz();
            $table->unique(['branch_id', 'product_id', 'batch_plain']);
            $table->index('product_id');
        });
        DB::statement('alter table branch_stock add constraint never_below_zero check (count >= 0)');

        Schema::create('stock_moves', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('stock_id')->constrained('branch_stock')->restrictOnDelete();
            $table->string('kind', 8)->comment('in, count, away, there, here, sold or back');
            $table->integer('amount')->comment('Plus or minus');
            $table->string('note', 160)->default('');
            $table->foreignUuid('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->string('actor', 120);
            $table->timestampTz('created_at');
            $table->index(['stock_id', 'id']);
        });
        DB::statement('revoke update, delete, truncate on stock_moves from bwm_app');

        // Which boxes went to which order. A line can come from two batches.
        Schema::create('order_picks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignUuid('order_line_id')->constrained('order_lines')->restrictOnDelete();
            $table->foreignUuid('stock_id')->constrained('branch_stock')->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->timestampsTz();
            $table->index('order_id');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignUuid('branch_id')->nullable()->constrained('vendor_branches')->restrictOnDelete();
            $table->timestampTz('branch_by')->nullable()->comment('After this it goes to the next branch');
            $table->jsonb('tried')->default('[]')->comment('Branches that did not take it, and why');
            $table->foreignUuid('replaces_id')->nullable()->comment('This order came in place of a late one')->constrained('orders')->restrictOnDelete();
            $table->index(['stage', 'branch_by']);
            $table->index('branch_id');
        });
        // More than one batch can stand here now.
        Schema::table('order_lines', fn (Blueprint $table) => $table->string('batch', 400)->nullable()->change());

        // HQ found another vendor. Only the centre can say yes: it is another contract, price and account.
        Schema::create('order_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->jsonb('lines')->comment('for, product, amount, price then');
            $table->string('why', 300);
            $table->string('stage', 6)->default('open')->comment('open, taken, no or ended');
            $table->string('answer', 300)->nullable();
            $table->timestampTz('ends_at');
            $table->timestampsTz();
            $table->index('order_id');
        });
        DB::statement("create unique index one_open_offer on order_offers (order_id) where stage = 'open'");

        foreach (['vendor_branches', 'branch_stock', 'order_offers'] as $table) {
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        foreach (['order_offers', 'order_picks', 'stock_moves'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('replaces_id');
            $table->dropColumn(['branch_by', 'tried']);
        });
        Schema::table('vendor_members', fn (Blueprint $table) => $table->dropConstrainedForeignId('branch_id'));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn('branch_hours'));
        Schema::dropIfExists('branch_stock');
        Schema::dropIfExists('vendor_branches');
    }
};
