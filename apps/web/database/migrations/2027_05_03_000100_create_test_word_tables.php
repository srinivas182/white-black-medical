<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What common tests look at, in plain words: each version, who read it, and where patients got stuck. Nothing here belongs to a centre or a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('word_readers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 7)->comment('doctor or speaker');
            $table->string('lang', 5)->nullable()->comment('Only a native speaker');
            $table->string('name', 80);
            $table->string('number', 30)->nullable()->comment('Registration of a doctor');
            $table->date('looked_up_on')->nullable()->comment('Day when somebody of HQ looked the number up');
            $table->boolean('test')->comment('Made on a test system. It never counts on the live one');
            $table->string('link_print', 64)->unique();
            $table->string('code_print', 64);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->date('until');
            $table->timestampTz('last_at')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->string('made_by', 120);
            $table->timestampsTz();
        });

        Schema::create('test_text_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('text_key', 40);
            $table->string('about', 400);
            $table->string('why', 400);
            $table->string('mark', 16);
            $table->string('by', 120);
            $table->uuid('reader_id')->nullable();
            $table->timestampTz('created_at', 6);
            $table->index(['text_key', 'created_at']);
        });

        Schema::create('test_text_reads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('text_key', 40);
            $table->string('mark', 16)->comment('Exactly these words');
            $table->string('answer', 4)->comment('yes, no or back');
            $table->string('words', 400)->nullable();
            $table->string('name', 120);
            $table->string('number', 30)->nullable();
            $table->uuid('reader_id')->nullable();
            $table->boolean('test');
            $table->timestampTz('created_at', 6);
            $table->index(['text_key', 'created_at']);
            $table->foreign('reader_id')->references('id')->on('word_readers');
        });

        Schema::create('test_text_stucks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('text_key', 40);
            $table->string('mark', 16);
            $table->string('lang', 5);
            $table->string('why', 10);
            $table->string('print', 64)->unique()->comment('One for each account and text. It leads back to nobody');
            $table->timestampTz('created_at', 6);
            $table->index(['text_key', 'mark']);
        });

        DB::statement('grant select, insert, update on word_readers to bwm_app');
        DB::statement('grant select, insert on test_text_versions, test_text_reads, test_text_stucks to bwm_app');
        DB::statement('revoke delete, truncate on word_readers from bwm_app');
        DB::statement('revoke update, delete, truncate on test_text_versions, test_text_reads, test_text_stucks from bwm_app');

        Schema::table('plain_tests', function (Blueprint $table): void {
            $table->string('text_key', 40)->nullable()->comment('Ready words that a doctor of the centre chose for this test');
            $table->jsonb('part_keys')->nullable()->comment('The same for each value');
        });
    }

    public function down(): void
    {
        Schema::table('plain_tests', fn (Blueprint $table) => $table->dropColumn(['text_key', 'part_keys']));
        array_map(Schema::dropIfExists(...), ['test_text_stucks', 'test_text_reads', 'test_text_versions', 'word_readers']);
    }
};
