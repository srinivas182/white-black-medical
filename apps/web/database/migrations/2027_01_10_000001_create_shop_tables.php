<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The store: companies that sell, their licences and their products. Directory tables: no centre and no patient is in here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs()->unique();
            $table->char('country', 2);
            $table->string('name', 120)->comment('Shown in the store');
            $table->string('company', 160)->comment('As it is registered');
            $table->string('company_number', 30);
            $table->string('vat_number', 20)->nullable();
            $table->string('town', 80);
            $table->string('phone', 30)->comment('Of the business, for buyers');
            $table->string('about', 600)->default('');
            $table->unsignedSmallInteger('return_days')->default(14);
            $table->string('stage', 12)->default('new')->index()->comment('new, active, paused or refused');
            $table->jsonb('checks');
            $table->string('reason', 300)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->unique(['country', 'company_number']);
        });

        Schema::create('vendor_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->text('name')->comment('Locked');
            $table->text('phone')->comment('Locked');
            $table->string('role', 60);
            $table->string('status', 10)->comment('invited, active or stopped');
            $table->timestampTz('invited_at');
            $table->timestampsTz();
            $table->unique(['vendor_id', 'account_id']);
            $table->index('account_id');
        });

        Schema::create('vendor_licences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('number', 60);
            $table->date('ends_on')->comment('The last day it is good');
            $table->string('stage', 10)->default('waiting')->comment('waiting, approved or refused');
            $table->string('reason', 300)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->unsignedSmallInteger('reminded')->nullable()->comment('Days before the end of the last reminder');
            $table->timestampsTz();
            $table->index(['vendor_id', 'kind', 'stage', 'ends_on']);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs()->unique();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->jsonb('wanted')->comment('What the vendor works on');
            $table->jsonb('shown')->nullable()->comment('What HQ approved and centres see');
            $table->string('stage', 10)->default('draft')->comment('Of wanted: draft, waiting, approved or refused');
            $table->string('reason', 300)->nullable();
            $table->boolean('off')->default(false)->comment('Taken out of the store by the vendor');
            $table->unsignedBigInteger('price_cents')->comment('With VAT');
            $table->string('stock', 10)->default('here');
            $table->unsignedSmallInteger('days')->default(3)->comment('Until it is at the door');
            // Copies of shown, for searching.
            $table->string('name', 120);
            $table->string('group', 20);
            $table->jsonb('needs')->comment('Licences without which nobody may see it');
            $table->text('search')->default('');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->index(['vendor_id', 'stage']);
            $table->index(['stage', 'sent_at']);
            $table->index(['group', 'approved_at']);
        });
        DB::statement("create index products_search on products using gin (to_tsvector('simple', search))");

        Schema::create('product_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('bytes');
            $table->timestampTz('created_at');
            $table->index('product_id');
        });

        Schema::create('product_views', function (Blueprint $table): void {
            $table->foreignUuid('product_id')->constrained('products')->restrictOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(1)->comment('Who looked is not kept');
            $table->primary(['product_id', 'day']);
        });

        Schema::create('vendor_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('actor', 120);
            $table->boolean('hq');
            $table->string('action', 40);
            $table->jsonb('details');
            $table->timestampTz('created_at');
            $table->index(['vendor_id', 'id']);
        });
        DB::statement('revoke update, delete, truncate on vendor_activities from bwm_app');
    }

    public function down(): void
    {
        foreach (['vendor_activities', 'product_views', 'product_photos', 'products', 'vendor_licences', 'vendor_members', 'vendors'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
