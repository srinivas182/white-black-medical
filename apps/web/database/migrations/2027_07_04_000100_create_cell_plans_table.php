<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a new cell shall be, written by one person and allowed by another one. The new server fetches it once with a code. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cell_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 30);
            $table->string('title', 80);
            $table->string('address', 200);
            $table->char('country', 2);
            $table->string('place', 120);
            $table->boolean('test')->default(false);
            $table->text('person')->comment('The first person of HQ there, encrypted');
            $table->text('phone')->comment('Encrypted');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('yes_id')->nullable()->constrained('hq_members');
            $table->string('yes_by', 120)->nullable();
            $table->timestampTz('yes_at', 6)->nullable();
            $table->char('code_hash', 64)->nullable()->unique()->comment('The code itself is shown once and kept nowhere');
            $table->timestampTz('code_until', 6)->nullable();
            $table->text('secret')->nullable()->comment('Encrypted. Gone when the cell works');
            $table->char('taken_mark', 64)->nullable()->comment('Which server has fetched it');
            $table->timestampTz('taken_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_by', 120)->nullable();
            $table->string('off_why', 300)->nullable();
        });
        // One plan at a time for a name.
        DB::statement('create unique index cell_plans_one on cell_plans (name) where off_at is null');
        DB::statement('alter table cell_plans add constraint cell_plans_two check (yes_id is null or yes_id <> made_id)');
        DB::statement('alter table cell_plans add constraint cell_plans_code check (code_hash is null or yes_id is not null)');
        DB::statement('grant select, insert on cell_plans to bwm_app');
        DB::statement('revoke update, delete, truncate on cell_plans from bwm_app');
        DB::statement('grant update (yes_id, yes_by, yes_at, code_hash, code_until, secret, taken_mark, taken_at, off_at, off_by, off_why) on cell_plans to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('cell_plans');
    }
};
