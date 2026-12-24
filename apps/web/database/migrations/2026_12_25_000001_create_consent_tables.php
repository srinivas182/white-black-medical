<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Directory tables: they belong to a person, not to a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete()->comment('Who answered');
            $table->string('purpose', 40);
            $table->boolean('answer');
            $table->string('text_version', 40)->comment('The exact words the person saw');
            $table->boolean('asked_person')->default(false)->comment('For another adult: the account holder asked them');
            $table->boolean('was_adult');
            $table->string('channel', 20);
            $table->timestampTz('created_at');
            $table->index(['person_id', 'purpose', 'id']);
        });

        Schema::create('account_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('action', 40);
            $table->text('details');
            $table->timestampTz('created_at');
            $table->index(['account_id', 'id']);
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->unsignedInteger('session_round')->default(1)->comment('Goes up when somebody signs out everywhere');
        });

        // Proof can only be added to.
        DB::statement('revoke update, delete, truncate on consents, account_events from bwm_app');
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('session_round'));
        Schema::dropIfExists('account_events');
        Schema::dropIfExists('consents');
    }
};
