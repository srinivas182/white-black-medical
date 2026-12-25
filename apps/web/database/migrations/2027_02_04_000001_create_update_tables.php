<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', fn (Blueprint $table) => $table->string('news_pace', 6)->default('normal')->comment('first, normal or last'));

        // What the program can do stands in packages/domain/updates.json. Here stands who has it.
        Schema::create('updates', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->string('state', 7)->comment('running, paused, back or done');
            $table->unsignedSmallInteger('percent')->default(0)->comment('0: only the first centres');
            $table->jsonb('first')->default('[]');
            $table->unsignedInteger('step')->default(1)->comment('Each step is judged by its own numbers');
            $table->string('why', 300)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('step_at');
            $table->timestampsTz();
        });

        Schema::create('update_events', function (Blueprint $table): void {
            $table->id();
            $table->string('update_key', 40);
            $table->string('actor', 160);
            $table->string('text', 400);
            $table->timestampTz('created_at');
            $table->index(['update_key', 'id']);
        });

        // Only numbers: how many pages, and how many of them went wrong, per hour.
        Schema::create('update_counts', function (Blueprint $table): void {
            $table->string('update_key', 40);
            $table->unsignedInteger('step');
            $table->timestampTz('hour');
            $table->boolean('with_it');
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('slow')->default(0);
            $table->primary(['update_key', 'step', 'hour', 'with_it']);
        });

        Schema::create('update_errors', function (Blueprint $table): void {
            $table->id();
            $table->string('update_key', 40);
            $table->foreignUuid('for_centre_id')->constrained('centres')->restrictOnDelete();
            $table->string('page', 160)->comment('Name of the page, never an address with a patient in it');
            $table->timestampTz('created_at');
            $table->index(['update_key', 'id']);
        });

        Schema::create('update_voices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('update_key', 40);
            $table->foreignUuid('for_centre_id')->constrained('centres')->restrictOnDelete();
            $table->uuid('staff_member_id');
            $table->boolean('good');
            $table->string('words', 300)->nullable();
            $table->timestampsTz();
            $table->unique(['update_key', 'for_centre_id', 'staff_member_id']);
        });

        Schema::create('releases', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 40);
            $table->string('version', 60);
            $table->string('step', 6)->comment('before, after or back');
            $table->boolean('ok');
            $table->jsonb('checks');
            $table->timestampTz('created_at');
        });

        DB::statement('revoke update, delete, truncate on update_events, releases from bwm_app');
    }

    public function down(): void
    {
        foreach (['releases', 'update_voices', 'update_errors', 'update_counts', 'update_events', 'updates'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn('news_pace'));
    }
};
