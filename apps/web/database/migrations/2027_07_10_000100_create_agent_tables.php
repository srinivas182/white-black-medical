<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** People who tell others about us. Like partners they stand outside the centres: nothing about a patient or a bill of a centre may ever stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->unique()->constrained('accounts');
            $table->text('name');
            $table->text('phone');
            $table->string('town', 80);
            $table->char('country', 2);
            $table->string('code', 12)->unique()->comment('Stands in the link of the agent');
            $table->uuid('parent_id')->nullable()->comment('The agent who brought this one. Never changed');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('agreed_at', 6)->comment('Said yes to the rules');
            $table->text('bank')->nullable()->comment('Encrypted');
            $table->timestampTz('bank_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_by', 120)->nullable();
            $table->string('off_why', 300)->nullable();
            $table->index('parent_id');
        });
        Schema::table('agents', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('agents'));
        Schema::create('agent_days', function (Blueprint $table): void {
            $table->foreignUuid('agent_id')->constrained('agents');
            $table->date('day');
            $table->string('way', 12)->default('')->comment('Where the link stood');
            $table->string('post', 40)->default('')->comment('Which template of the library');
            $table->integer('views')->default(0);
            $table->integer('people')->default(0)->comment('The first time in one browser on this day. Nothing of the person is kept');
            $table->integer('asked')->default(0);
            $table->primary(['agent_id', 'day', 'way', 'post']);
        });
        Schema::create('agent_centres', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres');
            $table->foreignUuid('agent_id')->constrained('agents');
            $table->timestampTz('since', 6);
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('ended_by', 120)->nullable();
            $table->string('ended_why', 300)->nullable();
            $table->index('agent_id');
        });
        Schema::create('agent_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('from_month');
            $table->jsonb('percents')->comment('One for each level, of what a centre has paid to HQ, without VAT');
            $table->integer('months')->comment('For how many months of a centre');
            $table->string('words', 600);
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('second_id')->nullable()->constrained('hq_members');
            $table->string('second_by', 120)->nullable();
            $table->timestampTz('second_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_why', 300)->nullable();
            $table->index('from_month');
        });
        Schema::create('agent_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_id')->constrained('agents');
            $table->integer('number');
            $table->jsonb('lines');
            $table->integer('total_cents');
            $table->text('bank')->comment('Encrypted. Where the money goes, as it stood on this day');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->date('paid_on')->nullable();
            $table->foreignUuid('paid_id')->nullable()->constrained('hq_members');
            $table->string('paid_by', 120)->nullable();
            $table->unique(['agent_id', 'number']);
        });
        Schema::table('join_requests', function (Blueprint $table): void {
            $table->foreignUuid('agent_id')->nullable()->constrained('agents');
        });

        foreach ([
            'agents add constraint agents_parent check (parent_id is null or parent_id <> id)',
            'agents add constraint agents_bank check ((bank is null) = (bank_at is null))',
            'agent_days add constraint agent_days_numbers check (views >= 0 and people >= 0 and asked >= 0)',
            "agent_plans add constraint agent_plans_numbers check (jsonb_typeof(percents) = 'array' and jsonb_array_length(percents) <= 10 and months between 1 and 120)",
            'agent_plans add constraint agent_plans_second check (second_id is null or second_id <> made_id)',
            'agent_papers add constraint agent_papers_paid check (total_cents > 0 and (paid_on is null) = (paid_id is null) and (paid_id is null or paid_id <> made_id))',
            // A centre came through a company or through a person, never both.
            'join_requests add constraint join_requests_through check (partner_id is null or agent_id is null)',
        ] as $rule) {
            DB::statement("alter table {$rule}");
        }

        $all = 'agents, agent_days, agent_centres, agent_plans, agent_papers';
        DB::statement("grant select, insert on {$all} to bwm_app");
        DB::statement("revoke update, delete, truncate on {$all} from bwm_app");
        DB::statement('grant update (name, phone, town, bank, bank_at, off_at, off_by, off_why) on agents to bwm_app');
        DB::statement('grant update (views, people, asked) on agent_days to bwm_app');
        DB::statement('grant update (ended_at, ended_by, ended_why) on agent_centres to bwm_app');
        DB::statement('grant update (second_id, second_by, second_at, off_at, off_why) on agent_plans to bwm_app');
        DB::statement('grant update (paid_on, paid_id, paid_by) on agent_papers to bwm_app');
    }

    public function down(): void
    {
        DB::statement('alter table join_requests drop constraint if exists join_requests_through');
        Schema::table('join_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('agent_id'));

        foreach (['agent_papers', 'agent_plans', 'agent_centres', 'agent_days', 'agents'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
