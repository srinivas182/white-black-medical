<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** HQ beside a hospital in its first weeks: who cares for it, talks, what was agreed, and who answers when. All of it is written by HQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospital_cares', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->foreignUuid('hq_member_id')->nullable()->constrained('hq_members')->comment('Null: nobody any more, the first weeks are over');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['for_centre_id', 'id']);
        });
        Schema::create('hospital_talks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->text('words')->comment('Written by HQ, without a patient and without a name of the hospital staff');
            $table->date('next_on')->nullable();
            $table->string('by', 120);
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->timestampTz('created_at', 6);
            $table->index(['for_centre_id', 'created_at']);
        });
        Schema::create('hospital_promises', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('talk_id')->constrained('hospital_talks');
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->string('words', 200);
            $table->string('who', 8)->comment('we or hospital');
            $table->date('due_on');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('done_at', 6)->nullable();
            $table->string('done_by', 120)->nullable();
            $table->string('done_words', 200)->nullable();
            $table->index(['for_centre_id', 'done_at']);
        });
        Schema::create('support_times', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedTinyInteger('weekday')->comment('1 is Monday');
            $table->unsignedSmallInteger('from_minute');
            $table->unsignedSmallInteger('until_minute')->comment('At most 1440. A night is two lines');
            $table->foreignUuid('hq_member_id')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('off_at', 6)->nullable();
            $table->index(['off_at', 'weekday']);
        });
        Schema::create('night_counts', function (Blueprint $table): void {
            $table->string('key', 30)->primary();
            $table->timestampTz('counted_at');
        });
        DB::statement('alter table support_times add constraint support_time_fits check (weekday between 1 and 7 and from_minute < until_minute and until_minute <= 1440)');
        DB::statement('grant select, insert on hospital_cares, hospital_talks, hospital_promises, support_times to bwm_app');
        DB::statement('grant select, insert, update on night_counts to bwm_app');
        DB::statement('revoke update, delete, truncate on hospital_cares, hospital_talks, hospital_promises, support_times from bwm_app');
        DB::statement('revoke delete, truncate on night_counts from bwm_app');
        DB::statement('grant update (done_at, done_by, done_words) on hospital_promises to bwm_app');
        DB::statement('grant update (off_at) on support_times to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['night_counts', 'support_times', 'hospital_promises', 'hospital_talks', 'hospital_cares']);
    }
};
