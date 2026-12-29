<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A ward without network: lists on paper, what is typed in later, and the practice of it. */
return new class extends Migration
{
    private const array KEPT = ['ward_prints', 'ward_lates', 'ward_gap_looks', 'ward_drills', 'ward_drill_rules'];

    private const array TABLES = ['ward_numbers', 'ward_gaps', ...self::KEPT];

    public function up(): void
    {
        $about = function (Blueprint $table, bool $ward = true): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);

            if ($ward) {
                $table->uuid('ward_id');
                $table->index(['centre_id', 'ward_id']);
                $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
            }
        };

        Schema::create('ward_numbers', function (Blueprint $table) use ($about): void {
            $about($table, false);
            $table->string('title', 80);
            $table->string('phone', 30);
            $table->unsignedSmallInteger('place');
            $table->timestampTz('off_at')->nullable();
            $table->uuid('off_by')->nullable();
        });

        Schema::create('ward_prints', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->unsignedSmallInteger('people')->comment('How many names stand on it');
            $table->string('way', 8)->comment('page: with network. kept: from the locked list on a computer');
            $table->timestampTz('printed_at');
        });

        Schema::create('ward_gaps', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->timestampTz('from_at');
            $table->timestampTz('until_at');
            $table->string('why', 10)->comment('network, power, program or other');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('checked_by')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->text('lesson')->nullable()->comment('Locked: what was good, and what was not');
        });
        DB::statement('alter table ward_gaps add constraint gap_ends check (until_at > from_at and (checked_by is null) = (checked_at is null) and (lesson is null or checked_at is not null))');

        $gap = function (Blueprint $table): void {
            $table->uuid('gap_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->index(['centre_id', 'gap_id']);
            $table->index(['centre_id', 'stay_id']);
            $table->foreign(['centre_id', 'gap_id'])->references(['centre_id', 'id'])->on('ward_gaps')->restrictOnDelete();
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
        };

        Schema::create('ward_lates', function (Blueprint $table) use ($about, $gap): void {
            $about($table, false);
            $gap($table);
            $table->string('kind', 5)->comment('task, care, seen, call or wrong');
            $table->uuid('task_id')->nullable()->comment('The task of a doctor that was done');
            $table->uuid('on_id')->nullable()->comment('The line that was wrong');
            $table->text('words')->nullable()->comment('Locked');
            $table->timestampTz('happened_at');
            $table->uuid('done_by')->comment('Whose name stands on the paper. made_by typed it');
        });
        DB::statement("alter table ward_lates add constraint late_line check ((kind = 'task') = (task_id is not null) and (kind = 'wrong') = (on_id is not null) and (words is not null or kind = 'task') and happened_at <= created_at)");
        // A line is wrong once.
        DB::statement('create unique index late_wrong_once on ward_lates (centre_id, on_id) where on_id is not null');

        Schema::create('ward_gap_looks', function (Blueprint $table) use ($about, $gap): void {
            $about($table, false);
            $gap($table);
            $table->string('kind', 5)->comment('in: all is typed in. none: nothing stood on paper. again: something is missing');
        });

        Schema::create('ward_drills', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->date('day');
            $table->jsonb('people')->comment('Ids of who took part');
            $table->jsonb('steps')->comment('What worked');
            $table->unsignedSmallInteger('minutes')->nullable()->comment('Until the list was in the hand');
            $table->text('words')->comment('Locked: what went wrong, and what we change');
        });

        Schema::create('ward_drill_rules', function (Blueprint $table) use ($about): void {
            $about($table, false);
            $table->unsignedSmallInteger('days')->comment('Each ward practises again after so many days');
            $table->string('words', 200)->comment('Who decided it');
        });

        foreach (self::TABLES as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        foreach (self::KEPT as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
