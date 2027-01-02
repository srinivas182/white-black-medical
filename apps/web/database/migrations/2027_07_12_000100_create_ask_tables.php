<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Questions on the website and in the program. Nothing about a patient may stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('number')->generatedAs()->always()->unique();
            $table->text('name')->comment('Encrypted');
            $table->text('phone')->comment('Encrypted');
            $table->string('phone_index', 64);
            $table->string('place', 120)->default('');
            $table->string('town', 80)->default('');
            $table->string('kind', 20);
            $table->integer('units')->nullable()->comment('Doctors, places or beds');
            $table->text('words')->nullable()->comment('Encrypted');
            $table->string('source', 10)->comment('site or hand');
            $table->foreignUuid('agent_id')->nullable()->constrained('agents');
            $table->string('stage', 8)->default('new');
            $table->foreignUuid('owner_id')->nullable()->constrained('hq_members');
            $table->timestampTz('meet_at')->nullable()->comment('The talk that was booked');
            $table->date('next_on')->nullable();
            $table->foreignUuid('join_request_id')->nullable()->constrained('join_requests');
            $table->string('lost_why', 300)->nullable();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('moved_at', 6);
            $table->index(['stage', 'next_on']);
            $table->index('meet_at');
            $table->index('phone_index');
        });
        Schema::create('lead_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('by', 120);
            $table->text('words')->comment('Encrypted');
            $table->timestampTz('created_at', 6);
            $table->index('lead_id');
        });
        Schema::create('lead_times', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->jsonb('days')->comment('1 is Monday');
            $table->string('from', 5);
            $table->string('until', 5);
            $table->smallInteger('at_once');
            $table->string('by', 120);
            $table->timestampTz('updated_at', 6);
        });
        Schema::create('ask_misses', function (Blueprint $table): void {
            $table->string('side', 10);
            $table->string('words', 120);
            $table->integer('times')->default(1);
            $table->timestampTz('last_at', 6);
            $table->primary(['side', 'words']);
        });
        Schema::create('ask_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('side', 10);
            $table->string('question', 120);
            $table->string('answer', 500);
            $table->string('words', 200)->default('');
            $table->string('web', 60)->default('');
            $table->string('state', 8)->comment('asked or agreed');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->string('agreed_by', 120)->nullable();
            $table->timestampTz('created_at', 6);
            $table->index(['side', 'state']);
        });

        foreach ([
            "leads add constraint leads_words check (stage in ('new', 'talk', 'shown', 'offer', 'order', 'won', 'lost') and source in ('site', 'hand') and (stage <> 'lost' or lost_why is not null))",
            'leads add constraint leads_order check (stage <> \'order\' or join_request_id is not null)',
            'lead_times add constraint lead_times_one check (id = 1 and at_once between 1 and 20)',
            "ask_misses add constraint ask_misses_side check (side in ('site', 'centre', 'vendor', 'me', 'hq', 'partner', 'agent') and times > 0)",
            "ask_answers add constraint ask_answers_state check (side in ('site', 'centre', 'vendor', 'me', 'hq', 'partner', 'agent') and state in ('asked', 'agreed') and (state = 'asked') = (agreed_by is null))",
        ] as $rule) {
            DB::statement("alter table {$rule}");
        }

        DB::statement('grant select, insert, delete on leads, lead_notes, ask_misses, ask_answers to bwm_app');
        DB::statement('revoke update, truncate on leads, lead_notes, ask_misses, ask_answers from bwm_app');
        DB::statement('grant update (name, place, town, kind, units, stage, owner_id, meet_at, next_on, join_request_id, lost_why, moved_at) on leads to bwm_app');
        DB::statement('grant select, insert, update on lead_times to bwm_app');
        DB::statement('grant usage on sequence lead_notes_id_seq to bwm_app');
        DB::statement('grant update (times, last_at) on ask_misses to bwm_app');
        DB::statement('grant update (state, agreed_by) on ask_answers to bwm_app');
    }

    public function down(): void
    {
        foreach (['ask_answers', 'ask_misses', 'lead_times', 'lead_notes', 'leads'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
