<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What HQ sells. This is between HQ and a centre, so it stands outside the centre and holds nothing about patients. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('item', 60)->comment('package:centre or module:diary');
            $table->unsignedInteger('price_cents')->comment('Per month, VAT inside');
            $table->date('from_day');
            $table->string('set_by', 120);
            $table->timestampTz('created_at');
            $table->index(['item', 'from_day']);
        });
        Schema::create('hq_package_modules', function (Blueprint $table): void {
            $table->string('package', 40)->primary();
            $table->jsonb('modules');
            $table->timestampsTz();
        });
        Schema::create('hq_company', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 160);
            $table->string('address', 300);
            $table->string('vat_number', 20)->nullable();
            $table->string('bank_details', 300);
            $table->timestampsTz();
        });
        Schema::create('centre_accounts', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->date('billed_from')->nullable()->comment('First month with an invoice. Empty: nothing is billed');
            $table->unsignedInteger('beds')->nullable();
            $table->string('name', 160)->nullable()->comment('Legal name on the invoice');
            $table->string('address', 300)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->timestampsTz();
        });
        Schema::create('centre_addons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('for_centre_id');
            $table->string('module', 40);
            $table->date('from_day');
            $table->date('until_day')->nullable()->comment('Last day');
            $table->string('bought_by', 120);
            $table->timestampsTz();
            $table->index(['for_centre_id', 'module']);
        });
        Schema::create('hq_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->unique();
            $table->uuid('corrects_id')->nullable()->unique()->comment('Filled: this credit note takes that invoice back');
            $table->uuid('for_centre_id')->index();
            $table->date('month');
            $table->date('day');
            $table->date('due_day');
            $table->integer('total_cents');
            $table->integer('vat_cents');
            $table->text('details')->comment('Locked: names, addresses and lines as they were on this day');
            $table->timestampTz('created_at');
            $table->index('month');
        });
        Schema::create('hq_invoice_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->constrained('hq_invoices')->restrictOnDelete();
            $table->integer('amount_cents');
            $table->date('day');
            $table->string('note', 200)->nullable();
            $table->uuid('undoes_id')->nullable()->unique();
            $table->uuid('key')->unique();
            $table->string('written_by', 120);
            $table->timestampTz('created_at');
        });
        Schema::create('addon_wishes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('module', 40);
            $table->uuid('asked_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'module']);
        });
        (new CentreSeparation(DB::connection()))->protect('addon_wishes');

        // Prices, invoices and payments are never changed. A mistake gets a new line.
        DB::statement('revoke update, delete, truncate on hq_prices, hq_invoices, hq_invoice_payments from bwm_app');
        DB::statement('revoke delete, truncate on centre_addons, centre_accounts, hq_company from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['addon_wishes', 'hq_invoice_payments', 'hq_invoices', 'centre_addons', 'centre_accounts', 'hq_company', 'hq_package_modules', 'hq_prices']);
    }
};
