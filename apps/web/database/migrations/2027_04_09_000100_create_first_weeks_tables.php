<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The first weeks of a centre: trainings, how the days go, and one list of what has to be repaired. All read by HQ, so nothing about patients. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('for_centre_id')->constrained('centres')->cascadeOnDelete();
            $table->foreignUuid('hq_member_id')->constrained('hq_members')->restrictOnDelete()->comment('Who trains');
            $table->string('trainer', 120);
            $table->string('kind', 5);
            $table->timestampTz('starts_at');
            $table->unsignedSmallInteger('minutes');
            $table->jsonb('topics');
            $table->jsonb('results')->comment('Topic: alone, again or left');
            $table->unsignedSmallInteger('people')->nullable()->comment('How many came. No names');
            $table->string('state', 7)->default('planned')->comment('planned, done or off');
            $table->string('note', 300)->nullable()->comment('Of HQ. Or why it was called off');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['state', 'starts_at']);
            $table->index(['for_centre_id', 'starts_at']);
        });

        Schema::create('training_answers', function (Blueprint $table): void {
            $table->foreignUuid('training_id')->constrained('trainings')->cascadeOnDelete();
            $table->char('mark', 64)->comment('Scrambled, so nobody answers twice. Not a name');
            $table->string('answer', 6);
            $table->primary(['training_id', 'mark']);
        });

        Schema::create('day_moods', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->constrained('centres')->cascadeOnDelete();
            $table->date('day');
            $table->string('mood', 4);
            $table->unsignedInteger('n')->comment('Only how many. Never who');
            $table->primary(['for_centre_id', 'day', 'mood']);
            $table->index('day');
        });

        Schema::create('day_mood_marks', function (Blueprint $table): void {
            $table->char('mark', 64)->primary()->comment('Scrambled, so nobody answers twice. Gone after two days');
            $table->date('day')->index();
        });

        Schema::table('centre_starts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('team')->default(0)->comment('People who work there');
            $table->unsignedSmallInteger('practised')->default(0)->comment('How many of them did something in the practice centre');
        });

        Schema::create('fixes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs()->always();
            $table->string('title', 120);
            $table->string('kind', 5);
            $table->string('harm', 5);
            $table->string('state', 5)->default('new')->comment('new, doing, done or no');
            $table->string('words', 600)->nullable()->comment('What everybody reads who asked');
            $table->string('by', 120);
            $table->uuid('key')->unique();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'ended_at']);
        });

        Schema::table('help_requests', function (Blueprint $table): void {
            $table->foreignUuid('fix_id')->nullable()->constrained('fixes')->nullOnDelete();
            $table->index('fix_id');
        });

        DB::statement('revoke truncate on trainings, training_answers, day_moods, fixes from bwm_app');
    }

    public function down(): void
    {
        Schema::table('help_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('fix_id'));
        Schema::table('centre_starts', fn (Blueprint $table) => $table->dropColumn(['team', 'practised']));
        array_map(Schema::dropIfExists(...), ['fixes', 'day_mood_marks', 'day_moods', 'training_answers', 'trainings']);
    }
};
