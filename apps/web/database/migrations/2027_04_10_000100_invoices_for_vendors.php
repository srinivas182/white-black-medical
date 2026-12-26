<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Vendors pay for their package too. One row of numbers for all invoices of HQ, so they stay in the same table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_invoices', function (Blueprint $table): void {
            // The program before this one still works: it always fills the centre, and finds no centre for an invoice of a vendor.
            $table->uuid('for_centre_id')->nullable()->change();
            $table->foreignUuid('vendor_id')->nullable()->index()->constrained('vendors')->restrictOnDelete();
        });
        DB::statement('alter table hq_invoices add constraint hq_invoices_one_owner check (num_nonnulls(for_centre_id, vendor_id) = 1)');

        Schema::create('vendor_terms', function (Blueprint $table): void {
            $table->foreignUuid('vendor_id')->primary()->constrained('vendors')->restrictOnDelete();
            $table->date('billed_from')->nullable()->comment('First month with an invoice. Empty: nothing is billed');
            $table->string('address', 300)->nullable()->comment('Stands on the invoice');
            $table->timestampsTz();
        });

        Schema::create('vendor_invoice_tells', function (Blueprint $table): void {
            $table->foreignUuid('invoice_id')->constrained('hq_invoices')->restrictOnDelete();
            $table->unsignedSmallInteger('step');
            $table->timestampTz('created_at');
            $table->primary(['invoice_id', 'step']);
        });

        Schema::create('vendor_trials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('step', 10);
            $table->boolean('ok');
            $table->string('words', 300);
            $table->string('by', 120);
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->index(['vendor_id', 'step', 'created_at']);
        });

        DB::statement('revoke delete, truncate on vendor_terms from bwm_app');
        DB::statement('revoke update, delete, truncate on vendor_invoice_tells, vendor_trials from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['vendor_trials', 'vendor_invoice_tells', 'vendor_terms']);
        DB::statement('alter table hq_invoices drop constraint hq_invoices_one_owner');
        // Invoices are never deleted. So this stops when a vendor has one already.
        Schema::table('hq_invoices', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('vendor_id');
        });
    }
};
