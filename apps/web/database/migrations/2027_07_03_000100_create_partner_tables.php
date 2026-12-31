<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Companies that bring centres to HQ. They stand outside the centres: nothing about a patient or a bill of a centre may ever stand here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('town', 80);
            $table->char('country', 2);
            $table->string('code', 12)->unique()->comment('Stands in the link that the partner gives to practices');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_by', 120)->nullable();
            $table->string('off_why', 300)->nullable();
        });
        Schema::create('partner_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('partners');
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->text('name');
            $table->text('phone');
            $table->string('role', 8)->comment('lead sees the money, helper does not');
            $table->string('state', 8)->default('invited');
            $table->timestampTz('invited_at', 6);
            $table->unique(['partner_id', 'account_id']);
            $table->index('account_id');
        });
        Schema::create('partner_terms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('partners');
            $table->date('from_month');
            $table->decimal('percent', 4, 1)->comment('Of what a centre has paid to HQ, without VAT');
            $table->integer('once_cents')->comment('When a centre has paid its first invoice');
            $table->integer('months')->comment('For how many months of a centre');
            $table->integer('target')->comment('New centres in three months');
            $table->string('words', 600);
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('second_id')->nullable()->constrained('hq_members');
            $table->string('second_by', 120)->nullable();
            $table->timestampTz('second_at', 6)->nullable();
            $table->string('yes_by', 120)->nullable();
            $table->timestampTz('yes_at', 6)->nullable();
            $table->timestampTz('off_at', 6)->nullable();
            $table->string('off_why', 300)->nullable();
            $table->index(['partner_id', 'from_month']);
        });
        Schema::create('partner_centres', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres');
            $table->foreignUuid('partner_id')->constrained('partners');
            $table->timestampTz('since', 6);
            $table->timestampTz('shares_at', 6)->nullable()->comment('The owner agreed that the partner sees how far the centre is');
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('ended_by', 120)->nullable();
            $table->string('ended_why', 300)->nullable();
            $table->index('partner_id');
        });
        Schema::create('partner_talks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('partners');
            $table->string('name', 120);
            $table->string('town', 80);
            $table->string('state', 8)->default('talk');
            $table->string('note', 200)->default('');
            $table->date('next_on')->nullable();
            $table->string('by', 120);
            $table->timestampsTz(6);
            $table->index(['partner_id', 'state']);
        });
        Schema::create('partner_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('partners');
            $table->integer('number');
            $table->json('lines');
            $table->integer('total_cents');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->date('paid_on')->nullable();
            $table->foreignUuid('paid_id')->nullable()->constrained('hq_members');
            $table->string('paid_by', 120)->nullable();
            $table->unique(['partner_id', 'number']);
        });
        Schema::table('join_requests', function (Blueprint $table): void {
            $table->foreignUuid('partner_id')->nullable()->constrained('partners');
        });
        Schema::create('branch_aims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('vendor_branches');
            $table->date('from_month');
            $table->integer('fee_cents')->comment('For each order that has arrived. Between the vendor and its branch, HQ has no part in it');
            $table->integer('target')->comment('Orders in a month');
            $table->string('made_by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['branch_id', 'from_month']);
        });

        foreach ([
            "partner_people add constraint partner_people_words check (role in ('lead', 'helper') and state in ('invited', 'active', 'stopped'))",
            'partner_terms add constraint partner_terms_numbers check (percent between 0 and 100 and once_cents >= 0 and months between 1 and 120 and target >= 0)',
            // Two people of HQ, and only then the partner.
            'partner_terms add constraint partner_terms_second check (second_id is null or second_id <> made_id)',
            'partner_terms add constraint partner_terms_yes check (yes_at is null or second_id is not null)',
            "partner_talks add constraint partner_talks_state check (state in ('talk', 'shown', 'asked', 'no'))",
            'partner_papers add constraint partner_papers_paid check (total_cents > 0 and (paid_on is null) = (paid_id is null) and (paid_id is null or paid_id <> made_id))',
            'branch_aims add constraint branch_aims_numbers check (fee_cents >= 0 and target >= 0)',
        ] as $rule) {
            DB::statement("alter table {$rule}");
        }

        $all = 'partners, partner_people, partner_terms, partner_centres, partner_talks, partner_papers, branch_aims';
        DB::statement("grant select, insert on {$all} to bwm_app");
        DB::statement("revoke update, delete, truncate on {$all} from bwm_app");
        DB::statement('grant update (off_at, off_by, off_why) on partners to bwm_app');
        DB::statement('grant update (name, phone, role, state, invited_at) on partner_people to bwm_app');
        DB::statement('grant update (second_id, second_by, second_at, yes_by, yes_at, off_at, off_why) on partner_terms to bwm_app');
        DB::statement('grant update (shares_at, ended_at, ended_by, ended_why) on partner_centres to bwm_app');
        DB::statement('grant update (state, note, next_on, by, updated_at), delete on partner_talks to bwm_app');
        DB::statement('grant update (paid_on, paid_id, paid_by) on partner_papers to bwm_app');
    }

    public function down(): void
    {
        Schema::table('join_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('partner_id'));

        foreach (['branch_aims', 'partner_papers', 'partner_talks', 'partner_centres', 'partner_terms', 'partner_people', 'partners'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
