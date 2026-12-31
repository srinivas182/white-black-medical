<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What centres have learned, starter sets that two people of HQ agree on, and how many centres chose which setting. */
return new class extends Migration
{
    public function up(): void
    {
        // The program before this one still works: it writes its three words as before, and one more word is allowed
        DB::statement('alter table library_items drop constraint library_items_kind');
        DB::statement("alter table library_items add constraint library_items_kind check (kind in ('way', 'list', 'report', 'lesson'))");

        Schema::create('starter_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->string('title', 80);
            $table->string('about', 400);
            $table->jsonb('packages');
            $table->jsonb('items');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('yes_id')->nullable()->constrained('hq_members');
            $table->string('yes_by', 120)->nullable();
            $table->timestampTz('yes_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_by', 120)->nullable();
            $table->string('off_why', 300)->nullable();
        });
        DB::statement('alter table starter_sets add constraint starter_sets_two check (yes_at is null or (yes_id is not null and yes_id <> made_id))');
        Schema::create('starter_set_uses', function (Blueprint $table): void {
            $table->foreignUuid('set_id')->constrained('starter_sets');
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->timestampTz('taken_at', 6);
            $table->primary(['set_id', 'for_centre_id']);
        });
        // Only sums. The database itself refuses a number that is so small that somebody could guess who it was.
        Schema::create('choice_sums', function (Blueprint $table): void {
            $table->char('country', 2);
            $table->string('package', 40);
            $table->string('choice', 40);
            $table->string('value', 20);
            $table->integer('centres')->nullable();
            $table->timestampTz('counted_at', 6);
            $table->primary(['country', 'package', 'choice', 'value']);
        });
        DB::statement("alter table choice_sums add constraint choice_sums_enough check ((value = 'rest' and centres is null) or centres >= 5)");
        DB::statement('grant select, insert on starter_sets, starter_set_uses to bwm_app');
        DB::statement('revoke update, delete, truncate on starter_sets, starter_set_uses, choice_sums from bwm_app');
        DB::statement('grant update (yes_id, yes_by, yes_at, off_at, off_by, off_why) on starter_sets to bwm_app');
        DB::statement('grant update (taken_at) on starter_set_uses to bwm_app');
        DB::statement('grant select, insert, delete on choice_sums to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('choice_sums');
        Schema::dropIfExists('starter_set_uses');
        Schema::dropIfExists('starter_sets');
        DB::statement("delete from library_uses where item_id in (select id from library_items where kind = 'lesson')");
        DB::statement("delete from library_items where kind = 'lesson'");
        DB::statement('alter table library_items drop constraint library_items_kind');
        DB::statement("alter table library_items add constraint library_items_kind check (kind in ('way', 'list', 'report'))");
    }
};
