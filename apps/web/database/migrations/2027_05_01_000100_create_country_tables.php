<?php

declare(strict_types=1);

use App\Country\Country;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Countries that HQ prepares, and who has said and checked what. Nothing of a centre and nothing of a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_plans', function (Blueprint $table): void {
            $table->char('code', 2)->primary();
            $table->string('title', 80);
            $table->string('by', 120);
            $table->timestampTz('created_at');
        });

        // Nobody can change a line. What counts is the last one.
        Schema::create('country_lines', function (Blueprint $table): void {
            $table->id();
            $table->char('country', 2);
            $table->string('item', 30);
            $table->string('kind', 10);
            $table->text('words')->default('');
            // Which answer was in front of the person. When the answer changes, the check does not count any more.
            $table->char('mark', 64);
            $table->string('person', 120)->default('');
            $table->string('source', 300)->default('');
            $table->date('on_day')->nullable();
            $table->string('by', 120);
            $table->foreignUuid('hq_member_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at');
            $table->index(['country', 'item', 'id']);
        });

        DB::statement('revoke update, delete, truncate on country_lines from bwm_app');
        DB::statement('revoke update, delete, truncate on country_plans from bwm_app');

        // The extra lock of a counsellor counted the days of South Africa. A cell of another country counts its own.
        $me = "nullif(current_setting('app.counsel', true), '')::uuid";
        $mine = "exists (select 1 from counsel_rooms r where r.id = room_id and r.counsellor_id = {$me})";

        foreach (['counsel_notes' => '', 'counsel_safety' => '(team and exists (select 1 from counsel_rooms n where n.safety_id = counsel_safety.id)) or '] as $table => $more) {
            $guest = "exists (select 1 from counsel_doors d where d.room_id = {$table}.room_id and d.staff_member_id = {$me} and d.closed_at is null and d.until_on >= (now() at time zone '".Country::zone()."')::date)";
            DB::statement("alter policy extra_lock on {$table} using ({$more}{$mine} or {$guest})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('country_lines');
        Schema::dropIfExists('country_plans');
    }
};
