<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Employers: who is let in, group days, papers about fitness without the illness, who said yes, who looked, and invoices. */
return new class extends Migration
{
    private const array TABLES = ['employers', 'employer_people', 'employer_workers', 'employer_days', 'employer_invoices', 'employer_seats', 'fit_papers', 'fit_yeses', 'fit_looks'];

    public function up(): void
    {
        Schema::create('employers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 120);
            $table->string('contact', 160);
            $table->string('address', 300)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->date('agreed_on')->comment('Day of the written agreement');
            $table->date('until');
            $table->unsignedSmallInteger('pay_days');
            $table->jsonb('checks')->comment('What may be booked: name on the invoice, price, VAT');
            $table->string('state', 7)->comment('on or stopped');
            $table->uuid('made_by');
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_why', 200)->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('employer_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('employer_id');
            $table->uuid('account_id');
            $table->text('name');
            $table->text('phone');
            $table->string('state', 7)->comment('invited, active or stopped');
            $table->timestampTz('invited_at');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'employer_id', 'account_id']);
            $table->foreign(['centre_id', 'employer_id'])->references(['centre_id', 'id'])->on('employers');
        });

        // Only so that somebody can choose after sign-in. No name of an employer or a person may ever stand here.
        Schema::create('employer_doors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->uuid('for_centre_id');
            $table->uuid('employer_id');
            $table->timestampTz('created_at');
            $table->unique(['account_id', 'employer_id']);
        });

        Schema::create('employer_workers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('employer_id');
            $table->text('name');
            $table->string('staff_number', 40)->nullable();
            $table->string('job', 80)->comment('What this person does at work. The doctor reads it');
            $table->text('phone')->nullable();
            $table->uuid('patient_id')->nullable()->comment('Set at the desk. The employer never sees it');
            $table->string('state', 3)->comment('on or off');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'employer_id'])->references(['centre_id', 'id'])->on('employers');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'employer_id', 'state']);
            $table->index(['centre_id', 'patient_id']);
        });
        DB::statement('create unique index employer_workers_one_file on employer_workers (centre_id, employer_id, patient_id) where patient_id is not null');

        Schema::create('employer_days', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('employer_id');
            $table->date('day');
            $table->string('starts', 5);
            $table->string('ends', 5);
            $table->unsignedSmallInteger('minutes');
            $table->unsignedSmallInteger('at_once');
            $table->string('place', 5)->comment('here or there');
            $table->string('address', 200)->nullable();
            $table->string('check_name', 80)->comment('As agreed. Stands on the invoice');
            $table->unsignedInteger('cents');
            $table->string('vat_kind', 8);
            $table->string('state', 4)->comment('open or off');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'employer_id'])->references(['centre_id', 'id'])->on('employers');
            $table->index(['centre_id', 'day']);
        });

        Schema::create('employer_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('employer_id');
            $table->unsignedInteger('number');
            $table->date('month');
            $table->date('day');
            $table->date('due_on');
            $table->jsonb('lines');
            $table->unsignedInteger('total_cents');
            $table->unsignedInteger('vat_cents');
            $table->text('details')->comment('Names, address and bank account as they were on this day');
            $table->uuid('made_by');
            $table->date('paid_on')->nullable();
            $table->uuid('paid_by')->nullable()->comment('Who saw the money in the account');
            $table->unsignedInteger('credit_number')->nullable();
            $table->date('credit_day')->nullable();
            $table->string('credit_why', 200)->nullable();
            $table->uuid('credit_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'credit_number']);
            $table->foreign(['centre_id', 'employer_id'])->references(['centre_id', 'id'])->on('employers');
        });
        DB::statement('create unique index employer_invoices_one on employer_invoices (centre_id, employer_id, month) where credit_number is null');

        Schema::create('employer_seats', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('day_id');
            $table->uuid('worker_id');
            $table->string('at', 5);
            $table->string('state', 6)->comment('booked, came, missed or off');
            $table->string('booked_by', 8)->comment('employer or centre');
            $table->timestampTz('marked_at')->nullable();
            $table->uuid('marked_by')->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'day_id'])->references(['centre_id', 'id'])->on('employer_days');
            $table->foreign(['centre_id', 'worker_id'])->references(['centre_id', 'id'])->on('employer_workers');
            $table->foreign(['centre_id', 'invoice_id'])->references(['centre_id', 'id'])->on('employer_invoices');
            $table->index(['centre_id', 'day_id']);
            $table->index(['centre_id', 'worker_id']);
        });
        DB::statement("create unique index employer_seats_one on employer_seats (centre_id, day_id, worker_id) where state <> 'off'");

        // What a doctor signed is never changed. A new paper takes its place.
        Schema::create('fit_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->uuid('key');
            $table->uuid('employer_id');
            $table->uuid('worker_id');
            $table->uuid('patient_id');
            $table->uuid('seat_id')->nullable();
            $table->string('kind', 6)->comment('fit, limits or unfit');
            $table->text('limits')->nullable()->comment('What this person must not do at work. Never why');
            $table->date('until')->nullable();
            $table->text('details')->comment('Names as they were on this day');
            $table->uuid('doctor_id');
            $table->uuid('replaces_id')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'replaces_id']);
            $table->foreign(['centre_id', 'worker_id'])->references(['centre_id', 'id'])->on('employer_workers');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'worker_id']);
        });

        Schema::create('fit_yeses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('paper_id');
            $table->string('way', 5)->comment('app, paper or here');
            $table->uuid('link_id')->nullable();
            $table->uuid('made_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_by', 7)->nullable()->comment('patient or centre');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'paper_id'])->references(['centre_id', 'id'])->on('fit_papers');
        });
        DB::statement('create unique index fit_yeses_one on fit_yeses (centre_id, paper_id) where ended_at is null');

        Schema::create('fit_looks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('paper_id');
            $table->uuid('person_id');
            $table->text('person')->comment('Name of the person at the employer');
            $table->date('day');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'paper_id', 'person_id', 'day']);
            $table->foreign(['centre_id', 'paper_id'])->references(['centre_id', 'id'])->on('fit_papers');
        });

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', array_diff(self::TABLES, ['fit_papers', 'fit_looks'])).' from bwm_app');
        DB::statement('revoke update, delete, truncate on fit_papers, fit_looks from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['employer_doors', 'fit_looks', 'fit_yeses', 'fit_papers', 'employer_seats', 'employer_invoices', 'employer_days', 'employer_workers', 'employer_people', 'employers']);
    }
};
