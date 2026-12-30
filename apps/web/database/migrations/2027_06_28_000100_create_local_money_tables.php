<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A tax that changes, ways to pay that people use in a country, the own number of a centre there, and the first vendor. */
return new class extends Migration
{
    public function up(): void
    {
        $two = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->string('source', 300)->comment('Where it stands');
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('checked_id')->nullable()->constrained('hq_members');
            $table->string('checked_by', 120)->nullable();
            $table->timestampTz('checked_at', 6)->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->string('off_by', 120)->nullable();
        };
        Schema::create('tax_changes', function (Blueprint $table) use ($two): void {
            $two($table);
            $table->date('from_day');
            $table->unsignedInteger('basis_points');
        });
        Schema::create('country_ways', function (Blueprint $table) use ($two): void {
            $two($table);
            $table->string('title', 60);
            $table->string('number_name', 60)->comment('What the number of the one who gets the money is called there');
            $table->string('number_hint', 60);
            $table->string('code_name', 60)->comment('What the code of a payment is called there');
            $table->string('expert', 120)->nullable()->comment('Who lives there and has read it');
            $table->string('expert_is', 120)->nullable();
            $table->date('read_on')->nullable();
            $table->index('country');
        });
        Schema::create('country_vendors', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('country', 2);
            $table->foreignUuid('vendor_id')->constrained('vendors');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('off_at')->nullable();
        });
        Schema::create('country_vendor_answers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('country_vendor_id')->constrained('country_vendors');
            $table->string('item', 20);
            $table->string('words', 500);
            $table->string('person', 120)->comment('Who has said it');
            $table->date('said_on');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
        });
        Schema::create('centre_ways', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->foreignUuid('way_id')->constrained('country_ways');
            $table->text('body')->comment('Locked. The number, and in whose name');
            $table->string('state', 8)->comment('waiting, agreed or stopped');
            $table->uuid('asked_by');
            $table->uuid('agreed_by')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'way_id', 'starts_at']);
        });
        Schema::create('local_payments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('payment_id');
            $table->foreignUuid('way_id')->constrained('country_ways');
            $table->string('title', 60);
            $table->text('code')->comment('Locked');
            $table->char('code_mark', 64)->comment('To find the same code again, without reading it');
            $table->timestampTz('created_at', 6);
            $table->unique('payment_id');
            $table->index(['centre_id', 'way_id', 'code_mark']);
        });
        Schema::create('way_days', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->foreignUuid('way_id')->constrained('country_ways');
            $table->date('day');
            $table->bigInteger('there_cents')->comment('What the list of the service shows');
            $table->text('words')->nullable()->comment('Locked. Why it is not the same');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'way_id', 'day', 'id']);
        });
        DB::statement('create unique index tax_changes_one_a_day on tax_changes (country, from_day) where off_at is null');
        DB::statement('create unique index country_vendors_one on country_vendors (country) where off_at is null');
        DB::statement("create unique index centre_ways_one_waits on centre_ways (centre_id, way_id) where state = 'waiting'");
        DB::statement('alter table tax_changes add constraint tax_change_two_people check (checked_id is null or checked_id <> made_by), add constraint tax_change_rate check (basis_points <= 5000)');
        DB::statement('alter table country_ways add constraint country_way_two_people check (checked_id is null or (checked_id <> made_by and expert is not null and expert_is is not null and read_on is not null))');
        DB::statement("alter table centre_ways add constraint centre_way_state check (state in ('waiting', 'agreed', 'stopped')), add constraint centre_way_two_people check (agreed_by is null or agreed_by <> asked_by), add constraint centre_way_start check (state <> 'agreed' or starts_at is not null)");
        $separation = app(CentreSeparation::class);

        foreach (['centre_ways', 'local_payments', 'way_days'] as $name) {
            $separation->protect($name);
        }

        DB::statement('grant select, insert on tax_changes, country_ways, country_vendors, country_vendor_answers to bwm_app');
        DB::statement('grant usage, select on sequence country_vendors_id_seq, country_vendor_answers_id_seq to bwm_app');
        DB::statement('revoke update, delete, truncate on tax_changes, country_ways, country_vendors, country_vendor_answers, centre_ways, local_payments, way_days from bwm_app');
        DB::statement('grant update (checked_id, checked_by, checked_at, off_at, off_by) on tax_changes to bwm_app');
        DB::statement('grant update (checked_id, checked_by, expert, expert_is, read_on, checked_at, off_at, off_by) on country_ways to bwm_app');
        DB::statement('grant update (off_at) on country_vendors to bwm_app');
        DB::statement('grant update (state, agreed_by, starts_at, ended_at) on centre_ways to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['way_days', 'local_payments', 'centre_ways', 'country_vendor_answers', 'country_vendors', 'country_ways', 'tax_changes']);
    }
};
