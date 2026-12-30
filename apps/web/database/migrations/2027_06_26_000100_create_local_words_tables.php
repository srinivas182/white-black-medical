<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Words and days of a country: languages that HQ adds, free days that are not each year, and texts that people did not understand. No patient stands in any of these. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('added_languages', function (Blueprint $table): void {
            $table->string('key', 3)->primary();
            $table->string('title', 60)->comment('In the language itself');
            $table->string('by', 120);
            $table->timestampTz('created_at');
        });
        Schema::create('extra_free_days', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->date('day');
            $table->string('title', 80);
            $table->string('source', 300);
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('checked_id')->nullable()->constrained('hq_members');
            $table->string('checked_by', 120)->nullable()->comment('Another person. Before that the day does not count');
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->string('off_by', 120)->nullable();
            $table->index(['country', 'day']);
        });
        Schema::create('word_doubts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('lang', 3);
            $table->string('word_id', 40);
            $table->string('mark', 16)->comment('Of the text that was read');
            $table->string('why', 8)->comment('word, long or wrong');
            $table->date('day')->comment('Only the day: nobody can find out who it was');
            $table->index(['lang', 'word_id']);
        });
        Schema::create('word_tries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('lang', 3);
            $table->string('word_id', 40);
            $table->string('mark', 16)->comment('Of the text that was read');
            $table->uuid('person')->comment('Made by chance for one sitting. No name anywhere');
            $table->string('result', 6)->comment('yes, partly or no');
            $table->string('said', 300)->nullable()->comment('What the person thought it says');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->unique(['person', 'lang', 'word_id']);
            $table->index(['lang', 'word_id']);
        });
        DB::statement('alter table extra_free_days add constraint free_day_two_people check (checked_id is null or checked_id <> made_by)');
        DB::statement('grant select, insert, delete on added_languages to bwm_app');
        DB::statement('grant select, insert on extra_free_days, word_doubts, word_tries to bwm_app');
        DB::statement('grant usage, select on sequence word_doubts_id_seq to bwm_app');
        DB::statement('revoke update, delete, truncate on extra_free_days, word_doubts, word_tries from bwm_app');
        DB::statement('revoke update, truncate on added_languages from bwm_app');
        DB::statement('grant update (checked_id, checked_by, checked_at, off_at, off_by) on extra_free_days to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['word_tries', 'word_doubts', 'extra_free_days', 'added_languages']);
    }
};
