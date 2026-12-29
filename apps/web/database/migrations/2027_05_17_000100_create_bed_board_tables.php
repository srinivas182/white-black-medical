<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a bed has, beds that are held for a planned day, and who cleans which bed. */
return new class extends Migration
{
    private const array TABLES = ['bed_marks', 'bed_holds', 'bed_cleanings', 'cleaning_aims'];

    public function up(): void
    {
        $start = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('bed_marks', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('name', 40)->comment('In the words of the hospital, for example Oxygen');
            $table->boolean('active')->default(true);
            $table->uuid('made_by');
            $table->timestampsTz();
        });
        DB::statement('create unique index bed_marks_name_once on bed_marks (centre_id, lower(name)) where active');

        Schema::table('beds', function (Blueprint $table): void {
            $table->jsonb('marks')->default('[]')->comment('Ids of bed_marks');
            $table->boolean('clean_first')->default(false);
            $table->string('clean_words', 120)->default('')->comment('For the cleaner. Nothing about a patient');
        });
        Schema::table('stays', function (Blueprint $table): void {
            $table->jsonb('wishes')->default('[]')->comment('Ids of bed_marks');
            $table->date('likely_on')->nullable()->comment('Goes most likely on this day. Not yet "may go"');
        });
        Schema::table('stay_plans', fn (Blueprint $table) => $table->jsonb('wishes')->default('[]')->comment('Ids of bed_marks'));

        Schema::create('bed_holds', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('bed_id');
            $table->uuid('plan_id');
            $table->boolean('at_once')->comment('Counts from now on. Else from the planned day on');
            $table->uuid('made_by');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_words', 200)->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'bed_id'])->references(['centre_id', 'id'])->on('beds')->restrictOnDelete();
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('stay_plans')->restrictOnDelete();
        });

        foreach (['bed_id', 'plan_id'] as $column) {
            DB::statement("create unique index bed_holds_{$column}_once on bed_holds (centre_id, {$column}) where ended_at is null");
        }

        Schema::create('bed_cleanings', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('bed_id');
            $table->timestampTz('dirty_at');
            $table->timestampTz('started_at')->nullable()->comment('Null: nobody said when it began');
            $table->uuid('started_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->boolean('clean')->nullable()->comment('False: it ended with a broken or closed bed');
            $table->timestampsTz();
            $table->index(['centre_id', 'done_at']);
            $table->foreign(['centre_id', 'bed_id'])->references(['centre_id', 'id'])->on('beds')->restrictOnDelete();
        });
        DB::statement('create unique index bed_cleanings_once on bed_cleanings (centre_id, bed_id) where done_at is null');
        DB::statement('alter table bed_cleanings add constraint cleaning_goes_forward check (done_at is null or (dirty_at <= done_at and (started_at is null or started_at <= done_at)))');

        Schema::create('cleaning_aims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->unsignedSmallInteger('minutes')->nullable()->comment('Null: taken out');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        DB::statement('revoke update on cleaning_aims from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        Schema::table('beds', fn (Blueprint $table) => $table->dropColumn(['marks', 'clean_first', 'clean_words']));
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn(['wishes', 'likely_on']));
        Schema::table('stay_plans', fn (Blueprint $table) => $table->dropColumn('wishes'));
    }
};
