<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Monitors in the theatre that send their numbers. We only listen. Tables are only added. */
return new class extends Migration
{
    /** Which columns the program may change. Empty: none. */
    private const array TABLES = [
        'monitors' => 'name, place, serial, machine_id, codes, state, key_print, key_at, beat_at, last_at, drift, strange, set_by',
        'monitor_links' => 'till, ended, ended_by, sure_by, sure_at',
        'monitor_numbers' => '',
        'monitor_marks' => 'undone_by, undone_at',
    ];

    public function up(): void
    {
        Schema::create('monitors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('place', 80)->comment('Where it stands');
            $table->string('serial', 60)->default('');
            $table->uuid('machine_id')->nullable()->comment('The same thing on the list of machines, with its service');
            $table->jsonb('codes')->comment('What each code of the device means here. A person has compared it');
            $table->string('state', 7)->default('off')->comment('off, on or stopped');
            $table->string('key_print', 64)->nullable()->comment('Only the print. The key is shown once');
            $table->timestampTz('key_at')->nullable();
            $table->timestampTz('beat_at')->nullable();
            $table->timestampTz('last_at')->nullable();
            $table->integer('drift')->default(0)->comment('Seconds by which our clock is ahead of the clock of the device');
            $table->jsonb('strange')->comment('Codes and units that nobody has explained. Never a value');
            $table->uuid('set_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key_print']);
            $table->foreign('machine_id')->references('id')->on('centre_machines')->restrictOnDelete();
        });

        // A person says: this monitor is with this patient now. Without such a line no number is kept.
        Schema::create('monitor_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('monitor_id');
            $table->uuid('case_id');
            $table->timestampTz('since', 6);
            $table->uuid('made_by');
            $table->timestampTz('till', 6)->nullable();
            $table->string('ended', 7)->nullable();
            $table->uuid('ended_by')->nullable();
            $table->uuid('sure_by')->nullable()->comment('Compared with the screen of the monitor');
            $table->timestampTz('sure_at', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'monitor_id'])->references(['centre_id', 'id'])->on('monitors')->restrictOnDelete();
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id']);
            $table->index(['centre_id', 'monitor_id', 'since']);
        });
        DB::statement('create unique index monitor_links_one on monitor_links (centre_id, monitor_id) where till is null');
        DB::statement('alter table monitor_links add constraint monitor_links_end check ((till is null) = (ended is null) and (till is null or till >= since))');

        Schema::create('monitor_numbers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('case_id');
            $table->uuid('link_id')->nullable()->comment('Null: a person has typed it');
            $table->uuid('made_by')->nullable();
            $table->uuid('key')->nullable();
            $table->timestampTz('told_at', 3)->nullable()->comment('As the clock of the device says');
            $table->timestampTz('at', 3)->comment('By our clock');
            $table->text('values')->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'link_id', 'told_at']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->foreign(['centre_id', 'link_id'])->references(['centre_id', 'id'])->on('monitor_links')->restrictOnDelete();
            $table->index(['centre_id', 'case_id', 'at']);
        });
        DB::statement('alter table monitor_numbers add constraint monitor_numbers_from check ((link_id is null) <> (made_by is null) and (link_id is null) = (told_at is null) and (made_by is null) = (key is null))');

        Schema::create('monitor_marks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->string('sign', 10)->nullable()->comment('Null: all of them');
            $table->timestampTz('since');
            $table->timestampTz('till');
            $table->text('words')->comment('Locked. Why these numbers are not true');
            $table->uuid('made_by');
            $table->uuid('undone_by')->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === '' || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(array_keys(self::TABLES)));
    }
};
