<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** News of the public website, written by HQ. Nothing about patients of a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_news', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 110)->unique();
            $table->string('title', 90);
            $table->string('text', 200)->comment('What the list shows');
            $table->text('body');
            $table->string('topic', 40);
            $table->string('page', 30)->comment('Where the button at the end leads');
            $table->string('idea', 40)->nullable()->comment('The prepared draft it began with');
            $table->uuid('picture')->nullable();
            $table->date('day')->nullable()->comment('From this day everybody sees it');
            $table->string('state', 10)->default('draft')->comment('draft, asked or agreed');
            $table->foreignUuid('made_by');
            $table->string('made_name', 120);
            $table->string('agreed_name', 120)->nullable();
            $table->string('note', 300)->nullable()->comment('Why the second person sent it back');
            $table->timestampsTz();
            $table->index(['state', 'day']);
        });
        DB::statement("alter table website_news add constraint website_news_state check (state in ('draft', 'asked', 'agreed'))");
        DB::statement("alter table website_news add constraint website_news_day check (state <> 'agreed' or day is not null)");
    }

    public function down(): void
    {
        Schema::dropIfExists('website_news');
    }
};
