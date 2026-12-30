<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What one centre lends to all others. It stands outside the centres, so nothing about a patient, a colleague or money may ever stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->string('kind', 10)->comment('way, list or report');
            $table->string('title', 80);
            $table->string('about', 400)->comment('For whom, and what is better with it');
            $table->json('body');
            $table->foreignUuid('from_centre_id')->constrained('centres')->comment('Only HQ sees it, never another centre');
            $table->timestampTz('created_at', 6);
            $table->boolean('medical')->nullable();
            $table->foreignUuid('read_id')->nullable()->constrained('hq_members');
            $table->string('read_by', 120)->nullable();
            $table->timestampTz('read_at', 6)->nullable();
            $table->string('doctor', 120)->nullable();
            $table->string('doctor_number', 40)->nullable();
            $table->date('doctor_on')->nullable();
            $table->foreignUuid('second_id')->nullable()->constrained('hq_members');
            $table->string('second_by', 120)->nullable();
            $table->timestampTz('out_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_by', 120)->nullable();
            $table->string('off_why', 300)->nullable();
            $table->index(['country', 'out_at']);
        });
        Schema::create('library_uses', function (Blueprint $table): void {
            $table->foreignUuid('item_id')->constrained('library_items');
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->timestampTz('taken_at', 6);
            $table->string('says', 8)->nullable();
            $table->timestampTz('said_at', 6)->nullable();
            $table->primary(['item_id', 'for_centre_id']);
        });
        DB::statement("alter table library_items add constraint library_items_kind check (kind in ('way', 'list', 'report'))");
        DB::statement('alter table library_items add constraint library_items_read check (out_at is null or (read_id is not null and medical is not null))');
        DB::statement('alter table library_items add constraint library_items_medical check (out_at is null or medical = false or (second_id is not null and second_id <> read_id and doctor is not null and doctor_number is not null and doctor_on is not null))');
        DB::statement("alter table library_uses add constraint library_uses_says check (says is null or says in ('yes', 'partly', 'no'))");
        DB::statement('grant select, insert on library_items, library_uses to bwm_app');
        DB::statement('revoke update, delete, truncate on library_items, library_uses from bwm_app');
        DB::statement('grant update (medical, read_id, read_by, read_at, doctor, doctor_number, doctor_on, second_id, second_by, out_at, off_at, off_by, off_why) on library_items to bwm_app');
        DB::statement('grant update (taken_at, says, said_at) on library_uses to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('library_uses');
        Schema::dropIfExists('library_items');
    }
};
