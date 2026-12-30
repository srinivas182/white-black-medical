<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where each kind of data stands, and what one cell has taken over from another one about its country. No patient and no centre. */
return new class extends Migration
{
    public function up(): void
    {
        $two = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('checked_id')->nullable()->constrained('hq_members');
            $table->string('checked_by', 120)->nullable();
            $table->timestampTz('checked_at', 6)->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->string('off_by', 120)->nullable();
        };
        Schema::create('data_places', function (Blueprint $table) use ($two): void {
            $two($table);
            $table->string('flow', 20)->comment('rule: what the law says. Else a kind of data');
            $table->string('answer', 5)->comment('Two letters of a country, many, none, or for the rule stay, ask or free');
            $table->string('words', 300)->comment('Company and place');
            $table->string('source', 300)->comment('Contract, letter or page');
            $table->index(['country', 'flow']);
        });
        Schema::create('country_packs', function (Blueprint $table) use ($two): void {
            $two($table);
            $table->string('cell', 30)->comment('From which cell it came');
            $table->json('body');
            $table->unsignedInteger('taken')->nullable();
        });
        DB::statement('create unique index data_places_one_waits on data_places (country, flow) where checked_at is null and off_at is null');
        DB::statement('create unique index data_places_one_counts on data_places (country, flow) where checked_at is not null and off_at is null');
        DB::statement('create unique index country_packs_one_waits on country_packs (country) where checked_at is null and off_at is null');
        DB::statement("alter table data_places add constraint data_place_two_people check (checked_id is null or checked_id <> made_by), add constraint data_place_answer check (case when flow = 'rule' then answer in ('stay', 'ask', 'free') else answer ~ '^([A-Z]{2}|many|none)$' end)");
        DB::statement('alter table country_packs add constraint country_pack_two_people check (checked_id is null or checked_id <> made_by)');
        DB::statement('grant select, insert on data_places, country_packs to bwm_app');
        DB::statement('revoke update, delete, truncate on data_places, country_packs from bwm_app');
        DB::statement('grant update (checked_id, checked_by, checked_at, off_at, off_by) on data_places to bwm_app');
        DB::statement('grant update (checked_id, checked_by, checked_at, off_at, off_by, taken) on country_packs to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['country_packs', 'data_places']);
    }
};
