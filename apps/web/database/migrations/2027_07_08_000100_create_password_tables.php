<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How a person proves who they are: a password, devices of their own, and fingerprint or face. Only hashes and public keys stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_passwords', function (Blueprint $table): void {
            $table->foreignUuid('account_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('hash', 255)->nullable()->comment('Empty: nobody has chosen one yet, or the owner said a new one may be chosen');
            $table->timestampTz('set_at')->nullable();
            $table->timestampTz('release_until')->nullable()->comment('Until then a code to the phone is enough to choose a new one');
            $table->string('released_by', 120)->nullable();
        });
        Schema::create('own_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained()->cascadeOnDelete();
            $table->string('key_hash', 64)->unique();
            $table->string('name', 80);
            $table->timestampTz('last_used_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
            $table->index(['account_id', 'expires_at']);
        });
        Schema::create('passkeys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained()->cascadeOnDelete();
            $table->string('credential', 1400)->unique()->comment('The name of the key, base64url');
            $table->jsonb('record')->comment('The public key and its counter. The secret one never leaves the device');
            $table->string('name', 80);
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('created_at');
            $table->index('account_id');
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['passkeys', 'own_devices', 'account_passwords']);
    }
};
