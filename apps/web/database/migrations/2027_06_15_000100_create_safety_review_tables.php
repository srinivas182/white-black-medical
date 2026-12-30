<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reviews by somebody from outside, what was found, and what happened to it. Of HQ, about the program. Nothing about a centre or a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('number')->generatedAs()->always();
            $table->string('kind', 8)->comment('care or security');
            $table->string('name', 80);
            $table->string('company', 100);
            $table->string('work', 200)->comment('Why this person can judge it');
            $table->string('scope', 1000)->comment('What to look at, and where the test system is');
            $table->date('until');
            $table->char('link_print', 64)->unique();
            $table->char('code_print', 64);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('free_at')->nullable()->comment('The person has said: I do not work for you, and I have not built it');
            $table->timestampTz('stopped_at')->nullable();
            $table->timestampTz('finished_at')->nullable()->comment('Only the person from outside can say it');
            $table->string('verdict', 2000)->nullable();
            $table->uuid('made_by');
            $table->string('made_name', 100);
            $table->timestampTz('created_at', 6);
        });

        Schema::create('review_points', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('number')->generatedAs()->always();
            $table->foreignUuid('review_id')->nullable()->constrained('safety_reviews')->restrictOnDelete()->comment('Null: we found it ourselves');
            $table->uuid('key')->unique();
            $table->string('kind', 8);
            $table->string('area', 10);
            $table->string('weight', 8);
            $table->string('title', 160);
            $table->string('words', 3000);
            $table->unsignedInteger('threat')->nullable()->comment('Number in our list of dangers');
            $table->uuid('made_by')->nullable()->comment('Null: the person from outside');
            $table->string('made_name', 100);
            $table->timestampTz('created_at', 6);
        });

        Schema::create('review_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUuid('point_id')->constrained('review_points')->restrictOnDelete();
            $table->uuid('key')->unique();
            $table->string('kind', 6)->comment('fixed, good, back or keep');
            $table->string('words', 2000);
            $table->string('proof', 500)->nullable()->comment('What shows it, for example the name of a test');
            $table->date('until')->nullable()->comment('Kept as it is until this day');
            $table->uuid('review_id')->nullable()->comment('Said by the person from outside');
            $table->uuid('made_by')->nullable();
            $table->string('made_name', 100);
            $table->timestampTz('created_at', 6);
            $table->index(['point_id', 'id']);
        });

        DB::statement("alter table review_lines add constraint review_line_whole check ((review_id is null) = (made_by is not null) and (kind <> 'keep' or until is not null) and (kind <> 'fixed' or proof is not null))");
        DB::statement('alter table review_points add constraint review_point_whole check ((review_id is null) = (made_by is not null))');
        // Whoever has to repair something can never make it smaller, or take it away.
        DB::statement('revoke update, delete, truncate on safety_reviews, review_points, review_lines from bwm_app');
        DB::statement('grant update (tries, free_at, stopped_at, finished_at, verdict) on safety_reviews to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('review_lines');
        Schema::dropIfExists('review_points');
        Schema::dropIfExists('safety_reviews');
    }
};
