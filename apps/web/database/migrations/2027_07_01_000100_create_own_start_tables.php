<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A doctor who begins alone: what HQ allows, and how far each one is. HQ reads this, so nothing about a patient may ever stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_requests', function (Blueprint $table): void {
            $table->text('council_number')->nullable()->comment('Locked. A person of HQ looks it up in the register');
            $table->foreignUuid('trying_centre_id')->nullable()->constrained('centres');
        });
        Schema::create('own_start_rules', function (Blueprint $table): void {
            $table->id();
            $table->boolean('open');
            $table->unsignedSmallInteger('free_days');
            $table->unsignedSmallInteger('keep_days')->comment('So long an unfinished start is kept');
            $table->unsignedSmallInteger('per_day')->comment('So many may begin on one day');
            $table->foreignUuid('hq_member_id')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
        });
        Schema::create('own_starts', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres');
            $table->timestampTz('begun_at', 6);
            $table->unsignedSmallInteger('steps')->default(0);
            $table->unsignedSmallInteger('exercises')->default(0)->comment('Done with made-up patients');
            $table->timestampTz('moved_at', 6);
            $table->date('kept_until');
            $table->timestampTz('sent_at', 6)->nullable()->comment('The numbers for the check are there');
            $table->timestampTz('opened_at', 6)->nullable();
            $table->unsignedSmallInteger('free_days')->nullable()->comment('As promised on the day of the opening');
            $table->date('free_until')->nullable();
            $table->string('answer', 10)->nullable()->comment('yes or no');
            $table->unsignedInteger('price_cents')->nullable()->comment('The price that stood beside the yes');
            $table->date('pays_from')->nullable();
            $table->string('answered_by', 120)->nullable();
            $table->timestampTz('answered_at', 6)->nullable();
            $table->string('words', 300)->nullable();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->index('begun_at');
        });
        DB::statement("alter table own_starts add constraint own_starts_answer check (answer is null or (answer in ('yes', 'no') and opened_at is not null and (answer = 'no' or (price_cents is not null and pays_from > free_until))))");
        DB::statement('create unique index own_starts_one_centre on join_requests (trying_centre_id) where stage in (\'new\', \'checking\')');
        DB::statement('grant select, insert on own_start_rules to bwm_app');
        DB::statement('grant usage on sequence own_start_rules_id_seq to bwm_app');
        DB::statement('revoke update, delete, truncate on own_start_rules from bwm_app');
        DB::statement('grant select, insert, update on own_starts to bwm_app');
        DB::statement('revoke delete, truncate on own_starts from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('own_starts');
        Schema::dropIfExists('own_start_rules');
        DB::statement('drop index if exists own_starts_one_centre');
        Schema::table('join_requests', fn (Blueprint $table) => $table->dropColumn(['council_number', 'trying_centre_id']));
    }
};
