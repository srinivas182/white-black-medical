<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which of two sites writes, and how the switch was practised. Nothing about a centre or a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_terms', function (Blueprint $table): void {
            $table->unsignedInteger('term')->primary()->comment('Goes up with each switch. The site with the highest one writes');
            $table->string('site', 30);
            $table->string('kind', 10)->comment('first, planned, forced, again');
            $table->string('by', 250);
            $table->string('why', 300);
            $table->timestampTz('last_line', 6)->nullable()->comment('The last work that came from the other site');
            $table->timestampTz('created_at', 6);
        });

        Schema::create('site_beats', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('site', 30);
            $table->string('version', 60);
            $table->jsonb('marks')->comment('Marks of the keys that show nothing of them');
            $table->text('word')->comment('A test word, locked with the key of the program');
            $table->timestampTz('at', 6);
        });

        Schema::create('site_practices', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->unsignedInteger('seconds')->comment('From the failure until people can work again');
            $table->unsignedInteger('lost')->nullable()->comment('Lines that were missing. Null: nobody counted');
            $table->boolean('ok');
            $table->boolean('real')->comment('At the hosting. Else on one computer');
            $table->string('words', 300);
            $table->string('by', 120);
            $table->uuid('key')->unique();
            $table->timestampTz('created_at', 6);
        });

        DB::statement('alter table site_beats add constraint one_beat check (id = 1)');
        DB::statement("alter table site_terms add constraint known_kind check (kind in ('first', 'planned', 'forced', 'again'))");

        Schema::table('watch_minutes', function (Blueprint $table): void {
            $table->unsignedInteger('board')->default(0)->comment('Emergency pages');
            $table->unsignedInteger('board_bad')->default(0)->comment('Broke or slow');
        });

        DB::statement('grant select, insert, update on site_beats to bwm_app');
        DB::statement('grant select, insert on site_terms, site_practices to bwm_app');
        DB::statement('revoke delete, truncate on site_beats from bwm_app');
        DB::statement('revoke update, delete, truncate on site_terms, site_practices from bwm_app');
    }

    public function down(): void
    {
        Schema::table('watch_minutes', fn (Blueprint $table) => $table->dropColumn(['board', 'board_bad']));
        array_map(Schema::dropIfExists(...), ['site_practices', 'site_beats', 'site_terms']);
    }
};
