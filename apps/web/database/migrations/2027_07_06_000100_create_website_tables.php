<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The public website of HQ, the words of the packages, and the email of an account. Nothing about patients of a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->unique();
            $table->jsonb('content');
            $table->string('state', 10)->comment('draft, asked, live or old');
            $table->foreignUuid('made_by');
            $table->string('made_name', 120);
            $table->string('agreed_name', 120)->nullable();
            $table->string('note', 300)->nullable()->comment('Why the second person sent it back');
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('live_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("alter table website_versions add constraint website_state check (state in ('draft', 'asked', 'live', 'old'))");
        DB::statement("create unique index website_one_live on website_versions ((true)) where state = 'live'");
        DB::statement("create unique index website_one_open on website_versions ((true)) where state in ('draft', 'asked')");
        Schema::create('website_pictures', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('bytes');
            $table->string('by', 120);
            $table->timestampTz('created_at');
        });
        Schema::create('hq_package_words', function (Blueprint $table): void {
            $table->string('package', 40)->primary();
            $table->string('for', 120);
            $table->jsonb('gets');
            $table->string('by', 120);
            $table->timestampsTz();
        });
        Schema::create('account_emails', function (Blueprint $table): void {
            $table->foreignUuid('account_id')->primary()->constrained()->cascadeOnDelete();
            $table->text('email')->comment('Locked');
            $table->string('email_index', 64)->unique()->comment('To find it without reading it');
            $table->timestampTz('confirmed_at');
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['account_emails', 'hq_package_words', 'website_pictures', 'website_versions']);
    }
};
