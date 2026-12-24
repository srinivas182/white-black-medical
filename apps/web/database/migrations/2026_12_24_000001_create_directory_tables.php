<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The directory: sign-in, the people under one phone number, and which centre lives in which cell.
 * These tables can move to a central database later, so centre tables never point to them with a foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('phone_index', 64)->unique();
            $table->text('phone');
            $table->text('authenticator_secret')->nullable();
            $table->timestampTz('authenticator_confirmed_at')->nullable();
            $table->unsignedBigInteger('authenticator_last_step')->nullable();
            $table->text('recovery_codes')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->text('first_name');
            $table->text('last_name');
            $table->text('birth_date');
            $table->string('relation', 20);
            $table->timestampsTz();
            $table->index('account_id');
        });

        Schema::create('sign_in_codes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('phone_index', 64)->index();
            $table->string('code_hash');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at')->index();
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at');
        });

        Schema::create('centres', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('cell', 20)->index();
            $table->char('country', 2);
            $table->string('package', 40);
            $table->string('status', 20)->default('active');
            $table->text('locked_key');
            $table->timestampsTz();
        });

        Schema::create('workplaces', function (Blueprint $table): void {
            $table->uuid('account_id');
            $table->uuid('centre_id');
            $table->timestampTz('created_at');
            $table->primary(['account_id', 'centre_id']);
        });

        Schema::create('hq_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->unique()->constrained('accounts')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('role', 60);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['hq_members', 'workplaces', 'centres', 'sign_in_codes', 'people', 'accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
