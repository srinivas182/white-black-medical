<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Costs, the bank file, shares of doctors, and months that are closed. We write down and compare. No money moves here. */
return new class extends Migration
{
    private const array TABLES = ['closed_months', 'cost_repeats', 'centre_costs', 'bank_files', 'bank_lines', 'bank_matches', 'share_terms', 'share_extras', 'doctor_statements'];

    /** Nothing dated in a closed month gets in here any more, whichever program tries it. */
    private const array GUARDED = ['bills' => 'day', 'payments' => 'day', 'safe_moves' => 'day', 'centre_costs' => 'day', 'share_extras' => 'month', 'doctor_statements' => 'month'];

    public function up(): void
    {
        // The newest line of a month says if it is closed. So who opened it again, and why, is never lost.
        Schema::create('closed_months', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->date('month')->comment('First day');
            $table->string('kind', 6)->comment('closed or opened');
            $table->text('body')->comment('Locked: the sheet of this moment, or the reason');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'month', 'id']);
        });

        Schema::create('cost_repeats', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id')->index();
            $table->string('kind', 12);
            $table->text('about')->comment('Locked: name, from whom');
            $table->unsignedBigInteger('cents');
            $table->unsignedBigInteger('vat_cents')->default(0);
            $table->unsignedSmallInteger('day_of_month');
            $table->date('from_month');
            $table->date('until')->nullable();
            $table->uuid('made_by');
            $table->uuid('approved_by')->nullable();
            $table->timestampsTz();
        });

        Schema::create('centre_costs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 12);
            $table->text('about')->comment('Locked: name, from whom, words');
            $table->bigInteger('cents')->comment('With VAT. Below zero: money that came back');
            $table->bigInteger('vat_cents')->default(0)->comment('The VAT that stands on the bill');
            $table->date('day')->comment('Of the bill. It counts in this month');
            $table->date('due_on');
            $table->date('paid_on')->nullable();
            $table->uuid('made_by');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->string('ended', 9)->nullable()->comment('refused or cancelled');
            $table->text('ended_because')->nullable()->comment('Locked');
            $table->boolean('photo')->default(false);
            $table->uuid('order_id')->nullable()->comment('From the store');
            $table->uuid('repeat_id')->nullable();
            $table->date('repeat_month')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'order_id']);
            $table->unique(['centre_id', 'repeat_id', 'repeat_month']);
            $table->index(['centre_id', 'day']);
            $table->index(['centre_id', 'paid_on', 'due_on']);
        });

        // The file itself is never kept.
        Schema::create('bank_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id')->index();
            $table->string('account_mark', 64)->nullable()->comment('To see if it is another account. The number cannot be read back');
            $table->string('account_end', 4)->nullable();
            $table->date('from_on');
            $table->date('to_on');
            $table->unsignedInteger('added');
            $table->unsignedInteger('known');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
        });

        Schema::create('bank_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('file_id');
            $table->date('day');
            $table->bigInteger('cents')->comment('Below zero: money went out');
            $table->text('words')->comment('Locked: a name of a patient can stand here');
            $table->string('mark', 64)->comment('The same line in the next file is not a new line');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'mark']);
            $table->index(['centre_id', 'day']);
        });

        Schema::create('bank_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('line_id');
            $table->string('kind', 9)->comment('payment, deposit, cost, statement, fee or other');
            $table->uuid('target_id')->nullable();
            $table->bigInteger('cents');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('undone_by')->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'line_id'])->references(['centre_id', 'id'])->on('bank_lines');
            $table->index(['centre_id', 'line_id']);
        });
        // Two people at the same moment cannot use one payment for two lines of the bank.
        DB::statement('create unique index bank_matches_once on bank_matches (centre_id, kind, target_id) where undone_at is null and target_id is not null');

        Schema::create('share_terms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->date('from_on');
            $table->text('terms')->comment('Locked: basis, percent, fixed sum per month, own rules per service, words');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'staff_member_id', 'from_on']);
        });

        Schema::create('share_extras', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->date('month');
            $table->text('body')->comment('Locked: cents and words');
            $table->uuid('undoes_id')->nullable()->unique();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'staff_member_id', 'month']);
        });

        Schema::create('doctor_statements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->date('month');
            $table->unsignedSmallInteger('version');
            $table->text('body')->comment('Locked: exactly what the doctor saw');
            $table->string('state', 7)->default('sent')->comment('sent, agreed or asked');
            $table->text('answer')->nullable()->comment('Locked');
            $table->timestampTz('answered_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'staff_member_id', 'month', 'version']);
            $table->index(['centre_id', 'month']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
        }

        foreach (['closed_months', 'share_terms', 'share_extras', 'bank_files'] as $table) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        // An amount and a day never change. Only what happens to the line afterwards is written.
        foreach ([
            'bank_lines' => null, 'centre_costs' => 'paid_on, approved_by, approved_at, ended, ended_because, photo, updated_at', 'cost_repeats' => 'until, approved_by, updated_at',
            'bank_matches' => 'undone_at, undone_by, updated_at', 'doctor_statements' => 'state, answer, answered_at, paid_on, updated_at',
        ] as $table => $columns) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            $columns === null || DB::statement("grant update ({$columns}) on {$table} to bwm_app");
        }

        DB::unprepared(<<<'SQL'
            create function refuse_closed_month() returns trigger language plpgsql as $$
            declare
                its_day date := (to_jsonb(new) ->> tg_argv[0])::date;
            begin
                if (select kind from closed_months where centre_id = new.centre_id and month = date_trunc('month', its_day)::date order by id desc limit 1) = 'closed' then
                    raise exception 'This month is closed.' using errcode = 'BW001';
                end if;

                return new;
            end
            $$;
            SQL);

        foreach (self::GUARDED as $table => $column) {
            DB::statement("create trigger {$table}_closed_month before insert on {$table} for each row execute function refuse_closed_month('{$column}')");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::GUARDED) as $table) {
            DB::statement("drop trigger if exists {$table}_closed_month on {$table}");
        }

        DB::statement('drop function if exists refuse_closed_month()');

        foreach (['doctor_statements', 'share_extras', 'share_terms', 'bank_matches', 'bank_lines', 'bank_files', 'centre_costs', 'cost_repeats', 'closed_months'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
