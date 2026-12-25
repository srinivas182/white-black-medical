<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Saved questions of a centre, and sums per month of centres that agreed to be counted by HQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centre_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->text('name')->comment('Locked');
            $table->jsonb('question')->comment('What, by what, which days, filters. Never an answer');
            $table->uuid('made_by');
            $table->jsonb('roles')->default('[]')->comment('Who else can open it');
            $table->string('every', 5)->default('never')->comment('never, week or month');
            $table->date('told_on')->nullable();
            $table->timestampsTz();
            $table->index(['centre_id', 'made_by']);
        });
        (new CentreSeparation(DB::connection()))->protect('centre_reports');

        Schema::table('centres', function (Blueprint $table): void {
            $table->timestampTz('counted_since')->nullable()->comment('The owner agreed that HQ counts this centre in groups. Empty: no');
            $table->uuid('counted_by')->nullable();
        });

        // One month of one centre, in numbers. It lies here only until the month is added up with the other centres, then it is deleted.
        Schema::create('hq_sums', function (Blueprint $table): void {
            $table->uuid('for_centre_id');
            $table->date('month');
            $this->numbers($table);
            $table->primary(['for_centre_id', 'month', 'cut', 'part']);
            $table->index('month');
        });

        // What HQ reads. Many centres together, small groups already taken out. A month is written once and never again.
        Schema::create('hq_trends', function (Blueprint $table): void {
            $table->date('month');
            $table->unsignedInteger('centres');
            $this->numbers($table, true);
            $table->primary(['month', 'cut', 'part']);
        });
        DB::statement('revoke update, delete, truncate on hq_trends from bwm_app');
        DB::statement('revoke truncate on hq_sums, centre_reports from bwm_app');
    }

    /** No name, no person, no service. Empty numbers: the group was too small. */
    private function numbers(Blueprint $table, bool $mayHide = false): void
    {
        $table->string('cut', 8)->comment('all, age or weekday');
        $table->string('part', 8)->default('');

        foreach (['people', 'visits', 'missed', 'waited', 'minutes'] as $column) {
            $table->unsignedBigInteger($column)->nullable($mayHide);
        }

        $table->timestampTz('made_at');
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_trends');
        Schema::dropIfExists('hq_sums');
        Schema::dropIfExists('centre_reports');
        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn(['counted_since', 'counted_by']));
    }
};
