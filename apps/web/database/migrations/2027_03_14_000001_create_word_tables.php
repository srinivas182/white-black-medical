<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Our own texts in other languages. They belong to HQ and hold nothing about a person or a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('word_texts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('lang', 3);
            $table->string('word_id', 16)->comment('From the English. Another English is another text');
            $table->text('en');
            $table->text('text');
            $table->string('state', 7)->default('draft')->comment('draft, half (one of two people checked it) or checked');
            $table->string('by', 80)->default('')->comment('Name of the native speaker who checked it');
            $table->string('second', 80)->default('')->comment('For health and consent a second person');
            $table->timestampTz('checked_at')->nullable();
            $table->string('written_by', 120);
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['lang', 'word_id']);
            $table->index(['lang', 'state']);
        });
        DB::statement("alter table word_texts add constraint word_texts_who check ((state = 'draft') or (by <> '' and checked_at is not null))");

        Schema::create('word_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('lang', 3);
            $table->string('word_id', 16);
            $table->string('what', 8)->comment('written, checked, second, back or import');
            $table->text('text');
            $table->string('name', 80)->default('')->comment('The native speaker');
            $table->string('by', 120)->comment('Who of HQ typed it');
            $table->timestampTz('created_at');
            $table->index(['lang', 'word_id', 'created_at']);
            $table->index(['lang', 'created_at']);
        });
        DB::statement('revoke update, delete, truncate on word_events from bwm_app');

        Schema::table('accounts', fn (Blueprint $table) => $table->string('language', 3)->nullable()->comment('Of the pages for patients. Empty: English'));
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('language'));
        Schema::dropIfExists('word_events');
        Schema::dropIfExists('word_texts');
    }
};
