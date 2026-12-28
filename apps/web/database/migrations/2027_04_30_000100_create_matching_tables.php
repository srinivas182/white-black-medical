<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Payment statements of medical aids, days that fit with the bank, money that is let go, and payment plans. */
return new class extends Migration
{
    private const array TABLES = ['file_shapes', 'remits', 'remit_lines', 'remit_notes', 'bank_days', 'bill_let_gos', 'pay_plans', 'pay_plan_bills', 'pay_plan_days'];

    public function up(): void
    {
        Schema::create('file_shapes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 5)->comment('bank or remit');
            $table->string('mark', 64)->comment('Of the names of the columns');
            $table->jsonb('columns')->comment('Which column is what');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'kind', 'mark']);
        });

        Schema::create('remits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('scheme', 80);
            $table->string('reference', 60)->default('')->comment('As the medical aid wrote it. A long number: only its end');
            $table->date('paid_on');
            $table->bigInteger('cents');
            $table->unsignedInteger('many');
            $table->uuid('line_id')->nullable()->comment('The line of the bank with this money');
            $table->boolean('tied_itself')->default(false);
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'line_id']);
            $table->foreign(['centre_id', 'line_id'])->references(['centre_id', 'id'])->on('bank_lines');
            $table->index(['centre_id', 'paid_on']);
        });

        Schema::create('remit_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('remit_id');
            $table->unsignedInteger('n');
            $table->text('said')->comment('Locked: number, member, patient, day and reason, as the medical aid wrote it');
            $table->bigInteger('asked')->nullable();
            $table->bigInteger('cents');
            $table->string('mark', 64)->comment('The same line is never written twice');
            $table->string('state', 6)->default('open')->comment('open, done or aside');
            $table->string('how', 6)->default('')->comment('itself or person');
            $table->uuid('bill_id')->nullable();
            $table->uuid('payment_id')->nullable();
            $table->boolean('made')->default(false)->comment('This line wrote the payment. Else it was there before');
            $table->uuid('answer_id')->nullable();
            $table->boolean('made_answer')->default(false);
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'mark']);
            $table->foreign(['centre_id', 'remit_id'])->references(['centre_id', 'id'])->on('remits');
            $table->index(['centre_id', 'remit_id', 'n']);
            $table->index(['centre_id', 'state']);
        });

        Schema::create('remit_notes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('remit_id');
            $table->uuid('line_id')->nullable();
            $table->text('words')->comment('Locked');
            $table->uuid('by_id');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'remit_id'])->references(['centre_id', 'id'])->on('remits');
            $table->index(['centre_id', 'remit_id', 'id']);
        });

        Schema::create('bank_days', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->date('day');
            $table->bigInteger('cents')->comment('What the bank showed when somebody said that this day fits');
            $table->uuid('by_id');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'day', 'id']);
        });

        Schema::create('bill_let_gos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->bigInteger('cents');
            $table->text('why')->comment('Locked');
            $table->string('state', 5)->default('asked')->comment('asked, yes or no');
            $table->uuid('asked_by');
            $table->uuid('said_by')->nullable();
            $table->timestampTz('said_at')->nullable();
            $table->boolean('alone')->default(false)->comment('Nobody else could say yes');
            $table->uuid('note_id')->nullable()->comment('The credit note');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills');
        });
        DB::statement("create unique index bill_let_gos_once on bill_let_gos (centre_id, bill_id) where state = 'asked'");

        Schema::create('pay_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->bigInteger('cents');
            $table->string('state', 7)->default('offered')->comment('offered, agreed, no or ended');
            $table->string('way', 5)->default('')->comment('app or paper');
            $table->text('why')->nullable()->comment('Locked: why it ended');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('said_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'state']);
        });
        DB::statement("create unique index pay_plans_once on pay_plans (centre_id, patient_id) where state in ('offered', 'agreed')");

        Schema::create('pay_plan_bills', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->uuid('bill_id');
            $table->bigInteger('cents')->comment('What the patient had to pay of this bill on that day');
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('pay_plans');
            $table->index(['centre_id', 'plan_id']);
        });

        Schema::create('pay_plan_days', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->date('due_on');
            $table->bigInteger('cents');
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('late_at')->nullable()->comment('The one message after a day was missed');
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('pay_plans');
            $table->index(['centre_id', 'plan_id', 'due_on']);
        });

        Schema::table('bank_matches', fn (Blueprint $table) => $table->boolean('by_itself')->default(false)->comment('Nobody had to tap'));
        DB::statement('grant update (by_itself) on bank_matches to bwm_app');

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on remit_notes, bank_days, pay_plan_bills from bwm_app');
    }

    public function down(): void
    {
        Schema::table('bank_matches', fn (Blueprint $table) => $table->dropColumn('by_itself'));
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
