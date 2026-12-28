<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Short lessons about orders and results, one champion for each centre, and what HQ learns from the answers. Nothing about a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('centre_id')->constrained('centres')->cascadeOnDelete();
            $table->foreignUuid('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->string('step', 20)->comment('Course and step from teach.json');
            $table->unsignedSmallInteger('version');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'staff_member_id', 'step', 'version']);
        });

        Schema::create('champions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('centre_id')->constrained('centres')->cascadeOnDelete();
            $table->foreignUuid('staff_member_id')->constrained('staff_members')->cascadeOnDelete();
            $table->foreignUuid('asked_by')->constrained('staff_members')->cascadeOnDelete();
            $table->string('state', 5)->default('asked')->comment('asked, yes, no or over');
            $table->timestampTz('since')->nullable()->comment('When this person said yes');
            $table->timestampsTz(6);
            $table->index(['centre_id', 'staff_member_id']);
        });

        DB::statement("create unique index champions_one_yes on champions (centre_id) where state = 'yes'");
        DB::statement("create unique index champions_one_asked on champions (centre_id) where state = 'asked'");

        // What HQ may see. A name stands here only while that person is champion and has said yes.
        Schema::create('champion_names', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres')->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestampTz('since');
        });

        Schema::create('champion_news', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 80);
            $table->string('words', 600);
            $table->string('by', 120);
            $table->uuid('key')->unique();
            $table->timestampTz('created_at', 6);
        });

        Schema::create('teach_counts', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres')->cascadeOnDelete();
            $table->string('reach', 6)->comment('all, some, none, or nobody has to. Never how many');
            $table->jsonb('courses')->comment('Course: all, some or none');
            $table->timestampTz('counted_at');
        });

        Schema::create('answer_votes', function (Blueprint $table): void {
            $table->string('article', 20);
            $table->char('mark', 64)->comment('Scrambled, so nobody counts twice. Not a name');
            $table->boolean('helped');
            $table->timestampTz('created_at', 6);
            $table->primary(['article', 'mark']);
        });

        Schema::create('answer_gaps', function (Blueprint $table): void {
            $table->char('words_mark', 64)->comment('Scrambled. The words themselves are not kept');
            $table->char('mark', 64)->comment('Scrambled person');
            $table->char('place', 64)->comment('Scrambled centre');
            $table->timestampTz('created_at', 6)->index();
            $table->primary(['words_mark', 'mark']);
        });

        Schema::create('answer_wishes', function (Blueprint $table): void {
            $table->string('words', 40)->primary()->comment('Only what many people in several centres looked for');
            $table->unsignedInteger('people');
            $table->timestampTz('created_at', 6);
        });

        $safe = new CentreSeparation(DB::connection());
        array_map($safe->protect(...), ['lesson_steps', 'champions']);
        DB::statement('grant select, insert on lesson_steps, champion_news to bwm_app');
        DB::statement('grant select, insert, update on champions, answer_votes to bwm_app');
        DB::statement('grant select, insert, update, delete on champion_names, teach_counts, answer_gaps, answer_wishes to bwm_app');
        DB::statement('revoke update, delete, truncate on lesson_steps, champion_news from bwm_app');
        DB::statement('revoke delete, truncate on champions, answer_votes from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['answer_wishes', 'answer_gaps', 'answer_votes', 'teach_counts', 'champion_news', 'champion_names', 'champions', 'lesson_steps']);
    }
};
