<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The chart by the hour, wishes and decisions, and the steps when somebody has died. */
return new class extends Migration
{
    private const array TABLES = ['care_sheets', 'hour_charts', 'hour_lines', 'care_words', 'last_steps'];

    public function up(): void
    {
        Schema::create('care_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 5)->comment('hours: lines of a chart. last: steps and papers when somebody has died');
            $table->uuid('replaces_id')->nullable();
            $table->string('name', 80);
            $table->jsonb('body');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement("create unique index care_sheets_one_last on care_sheets (centre_id) where kind = 'last' and signed_at is not null and off_at is null");
        DB::statement('alter table care_sheets add constraint care_sheet_two_people check (signed_by is null or signed_by <> made_by)');

        Schema::create('hour_charts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('sheet_id');
            $table->uuid('key');
            $table->uuid('began_by');
            $table->timestampTz('began_at');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('care_sheets')->restrictOnDelete();
        });
        DB::statement('create unique index hour_charts_one on hour_charts (centre_id, stay_id) where ended_at is null');

        Schema::create('hour_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('chart_id');
            $table->uuid('key');
            $table->timestampTz('hour')->comment('For which hour it was written');
            $table->text('body')->comment('Locked. Values, a note, and why it was corrected');
            $table->uuid('corrects_id')->nullable();
            $table->uuid('staff_id');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'corrects_id']);
            $table->foreign(['centre_id', 'chart_id'])->references(['centre_id', 'id'])->on('hour_charts')->restrictOnDelete();
            $table->foreign(['centre_id', 'corrects_id'])->references(['centre_id', 'id'])->on('hour_lines')->restrictOnDelete();
            $table->index(['centre_id', 'chart_id', 'hour']);
        });
        // Two people write the same hour at once: one of them reads the other first.
        DB::statement('create unique index hour_lines_one on hour_lines (centre_id, chart_id, hour) where corrects_id is null');

        Schema::create('care_words', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('key');
            $table->string('kind', 8)->comment('wish, decision, agree or off');
            $table->text('body')->comment('Locked');
            $table->uuid('staff_id');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->index(['centre_id', 'stay_id', 'id']);
        });

        Schema::create('last_steps', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('sheet_id')->nullable();
            $table->uuid('key');
            $table->string('kind', 5)->comment('time, done, skip, undo, note or hand');
            $table->text('body')->comment('Locked');
            $table->uuid('staff_id');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('care_sheets')->restrictOnDelete();
            $table->index(['centre_id', 'stay_id', 'id']);
        });

        foreach (self::TABLES as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        DB::statement('grant update (signed_by, signed_at, off_by, off_at) on care_sheets to bwm_app');
        DB::statement('grant update (ended_by, ended_at) on hour_charts to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
