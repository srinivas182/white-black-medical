<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Names of tests as people say them in a country, which tests of several laboratories are the same, and files of results from outside. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_tests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->string('title', 80);
            $table->json('names')->comment('Other names and short names');
            $table->string('source', 300);
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('checked_id')->nullable()->constrained('hq_members');
            $table->string('checked_by', 120)->nullable();
            $table->string('expert', 120)->nullable()->comment('Who works in a laboratory there and has read it');
            $table->string('expert_is', 120)->nullable();
            $table->date('read_on')->nullable();
            $table->timestampTz('checked_at', 6)->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->string('off_by', 120)->nullable();
            $table->index('country');
        });
        Schema::create('test_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('test_id');
            $table->foreignUuid('country_test_id')->constrained('country_tests');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('off_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->index(['centre_id', 'country_test_id']);
        });
        Schema::create('outside_names', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('lab_id');
            $table->json('names')->comment('What a name, a word or a unit of this laboratory means here');
            $table->timestampsTz();
            $table->unique(['centre_id', 'lab_id']);
        });
        Schema::create('outside_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('lab_id');
            $table->text('body')->comment('Locked. Number of the report, who signed, and what a person has to look at');
            $table->unsignedInteger('taken');
            $table->unsignedInteger('same');
            $table->unsignedInteger('look');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'created_at']);
        });
        DB::statement('create unique index test_links_one on test_links (centre_id, test_id) where off_at is null');
        DB::statement('alter table country_tests add constraint country_test_two_people check (checked_id is null or (checked_id <> made_by and expert is not null and expert_is is not null and read_on is not null))');
        $separation = app(CentreSeparation::class);

        foreach (['test_links', 'outside_names', 'outside_files'] as $name) {
            $separation->protect($name);
        }

        DB::statement('grant select, insert on country_tests to bwm_app');
        DB::statement('revoke update, delete, truncate on country_tests, test_links, outside_files from bwm_app');
        DB::statement('revoke delete, truncate on outside_names from bwm_app');
        DB::statement('grant update (checked_id, checked_by, expert, expert_is, read_on, checked_at, off_at, off_by) on country_tests to bwm_app');
        DB::statement('grant update (off_at, off_by) on test_links to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['outside_files', 'outside_names', 'test_links', 'country_tests']);
    }
};
