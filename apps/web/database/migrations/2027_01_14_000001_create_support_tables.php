<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Questions to HQ, and looking into a centre with its yes. Outside the centres, so nothing about patients may be written here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs()->unique();
            $table->string('kind', 10)->comment('centre, vendor or me');
            $table->uuid('for_centre_id')->nullable()->index();
            $table->uuid('vendor_id')->nullable()->index();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->text('name')->comment('Locked');
            $table->text('phone')->comment('Locked');
            $table->string('topic', 30);
            $table->string('page', 120)->nullable()->comment('Where the person was, without IDs');
            $table->string('stage', 10)->default('open')->comment('open: HQ answers. answered: the person reads. done');
            $table->boolean('urgent')->default(false);
            $table->timestampTz('waiting_since')->nullable()->comment('Since when HQ has to answer');
            $table->timestampTz('first_answer_at')->nullable();
            $table->boolean('unread')->default(false)->comment('An answer nobody has opened');
            $table->timestampsTz();
            $table->index(['stage', 'urgent', 'waiting_since']);
            $table->index(['account_id', 'unread']);
        });

        Schema::create('help_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('request_id')->constrained('help_requests')->restrictOnDelete();
            $table->boolean('from_hq');
            $table->text('author')->comment('Locked');
            $table->text('words')->comment('Locked');
            $table->timestampTz('created_at');
            $table->index('request_id');
        });

        Schema::create('support_looks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('for_centre_id')->index();
            $table->foreignUuid('request_id')->constrained('help_requests')->restrictOnDelete();
            $table->foreignUuid('hq_member_id')->constrained('hq_members')->restrictOnDelete();
            $table->string('hq_name', 120);
            $table->jsonb('areas');
            $table->string('why', 300);
            $table->unsignedSmallInteger('hours');
            $table->string('state', 10)->default('asked')->comment('asked, open, refused or ended');
            $table->string('answered_by', 120)->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'ends_at']);
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->timestampTz('new_owner_asked_at')->nullable()->comment('Somebody says: this number is mine now');
            $table->timestampTz('parked_at')->nullable()->comment('The number went to somebody else');
        });
        DB::statement('revoke update, delete, truncate on help_messages from bwm_app');
        DB::statement('revoke delete, truncate on help_requests, support_looks from bwm_app');
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn(['new_owner_asked_at', 'parked_at']));
        array_map(Schema::dropIfExists(...), ['support_looks', 'help_messages', 'help_requests']);
    }
};
