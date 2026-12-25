<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Buying. What a centre thinks about before it buys stays inside the centre: basket, request and limit.
 * An order belongs to two sides, so it stands outside, like the directory. It names no patient and nobody who asked.
 */
return new class extends Migration
{
    private const array INSIDE = ['basket_lines', 'buy_requests', 'buy_settings'];

    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->jsonb('pay_ways')->default('[]')->comment('first, delivery, later. Empty: nobody can buy yet');
            $table->unsignedSmallInteger('pay_days')->default(30);
            $table->unsignedSmallInteger('answer_days')->default(2)->comment('Working days until the yes');
        });

        Schema::create('vendor_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->text('details')->comment('Locked');
            $table->string('state', 10)->comment('waiting, agreed or stopped');
            $table->uuid('asked_by');
            $table->uuid('agreed_by')->nullable();
            $table->boolean('first')->default(false);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampsTz();
            $table->index(['vendor_id', 'state', 'starts_at']);
        });
        DB::statement("create unique index one_vendor_account_waits on vendor_accounts (vendor_id) where state = 'waiting'");

        Schema::create('basket_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->uuid('product_id');
            $table->unsignedSmallInteger('amount');
            $table->unsignedBigInteger('price_cents')->comment('When it was put in');
            $table->timestampsTz();
            $table->unique(['centre_id', 'staff_member_id', 'product_id']);
        });

        Schema::create('buy_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('asked_by');
            $table->text('why')->comment('Locked');
            $table->text('delivery')->comment('Locked');
            $table->jsonb('lines')->comment('product, amount, price then');
            $table->string('state', 10)->default('waiting')->comment('waiting, approved, refused or withdrawn');
            $table->uuid('answered_by')->nullable();
            $table->text('reason')->nullable()->comment('Locked');
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->index(['centre_id', 'state', 'created_at']);
        });

        Schema::create('buy_settings', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->unsignedBigInteger('manager_limit_cents')->default(0);
            $table->timestampsTz();
        });

        foreach (self::INSIDE as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
        }

        Schema::create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 1001')->unique();
            $table->uuid('for_centre_id');
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('centre_name', 160);
            $table->text('delivery')->comment('Locked');
            $table->unsignedBigInteger('total_cents');
            $table->unsignedBigInteger('vat_cents')->nullable();
            $table->string('stage', 10)->default('sent');
            $table->string('pay_way', 10);
            $table->string('pay_state', 6)->default('open');
            // The promises of the day of the order. A later change by the vendor does not count for it.
            $table->unsignedSmallInteger('return_days');
            $table->unsignedSmallInteger('pay_days');
            $table->unsignedSmallInteger('store_days');
            $table->timestampTz('answer_by');
            $table->date('deliver_by')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('invoice', 40)->nullable();
            $table->string('carrier', 160)->nullable();
            $table->string('reason', 300)->nullable();
            $table->jsonb('told')->default('[]')->comment('Which reminders went out');
            $table->timestampsTz();
            $table->index(['for_centre_id', 'created_at']);
            $table->index(['vendor_id', 'created_at']);
            $table->index(['stage', 'answer_by']);
        });

        Schema::create('order_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('unit', 60);
            $table->string('code', 60)->default('');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedSmallInteger('amount');
            $table->boolean('sterile');
            $table->unsignedSmallInteger('warranty');
            $table->string('batch', 60)->nullable()->comment('To find every buyer when a batch is called back');
            $table->index('order_id');
            $table->index(['product_id', 'batch']);
        });

        Schema::create('order_returns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('reason', 10);
            $table->string('words', 500)->default('');
            $table->string('wants', 6)->comment('money or new');
            $table->jsonb('lines')->comment('line, name, amount');
            $table->unsignedBigInteger('amount_cents');
            $table->boolean('off')->default(false)->comment('Not paid yet: it comes off what is to pay');
            $table->string('stage', 10)->default('asked');
            $table->string('answer', 300)->nullable();
            $table->string('how', 300)->nullable();
            $table->string('referee_words', 500)->nullable();
            $table->string('judge', 500)->nullable();
            $table->timestampTz('judged_at')->nullable();
            $table->timestampTz('due_at')->nullable()->comment('After this the centre can ask HQ');
            $table->boolean('told')->default(false);
            $table->timestampsTz();
            $table->index('order_id');
            $table->index(['stage', 'due_at']);
        });

        Schema::create('order_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('side', 6)->comment('centre, vendor or hq');
            $table->string('text', 700)->comment('Both sides read it');
            $table->timestampTz('created_at');
            $table->index(['order_id', 'id']);
        });

        DB::statement('revoke update, delete, truncate on order_events from bwm_app');

        foreach (['buy_requests', 'orders', 'order_lines', 'order_returns', 'vendor_accounts'] as $table) {
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        foreach (['order_events', 'order_returns', 'order_lines', 'orders', 'vendor_accounts', ...self::INSIDE] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn(['pay_ways', 'pay_days', 'answer_days']));
    }
};
