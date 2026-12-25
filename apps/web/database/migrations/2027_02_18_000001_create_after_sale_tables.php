<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * After the sale. The list of machines belongs to the centre alone. Work on a machine, a loan and a quote belong
 * to two sides, so they stand outside, like orders. None of them names a patient or who asked inside the centre.
 */
return new class extends Migration
{
    private const array INSIDE = ['centre_machines', 'machine_lines'];

    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->unsignedSmallInteger('sales_discount')->default(10)->comment('Percent under the store price that a sales agent can give alone');
        });

        Schema::table('order_returns', function (Blueprint $table): void {
            $table->uuid('collector_id')->nullable();
            $table->date('day')->nullable();
            $table->text('code')->nullable()->comment('Locked');
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->timestampTz('taken_at')->nullable();
            $table->text('taken_by')->nullable()->comment('Locked: name');
            $table->text('given_by')->nullable()->comment('Locked: name');
            $table->string('taken_proof', 6)->nullable()->comment('code, or none');
            $table->string('taken_state', 10)->nullable();
            $table->string('taken_words', 300)->nullable();
            $table->boolean('taken_photo')->default(false);
            $table->timestampTz('looked_at')->nullable();
            $table->text('looked_by')->nullable()->comment('Locked: name');
            $table->string('looked', 12)->nullable();
            $table->string('looked_words', 300)->nullable();
            $table->string('goes_to', 8)->nullable();
            $table->string('credit_note', 40)->nullable();
            $table->index(['collector_id', 'taken_at']);
        });

        Schema::create('centre_machines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 160);
            $table->string('serial', 60)->default('');
            $table->string('serial_plain', 60)->default('');
            $table->string('place', 60)->default('');
            $table->boolean('radiation')->default(false);
            $table->boolean('keeps_data')->default(false)->comment('Names or pictures of patients are inside');
            $table->uuid('vendor_id')->nullable()->comment('Who helps with it here');
            $table->string('helper', 160)->default('')->comment('Somebody outside the store');
            $table->uuid('setup_job_id')->nullable();
            $table->uuid('loan_id')->nullable()->comment('It belongs to the vendor');
            $table->date('got_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->unsignedSmallInteger('service_months')->default(12);
            $table->date('service_on')->nullable();
            $table->unsignedSmallInteger('check_months')->default(0)->comment('0: it measures nothing');
            $table->date('check_on')->nullable();
            $table->string('stage', 5)->default('use')->comment('use, out, away or gone');
            $table->string('out_why', 10)->nullable();
            $table->string('out_words', 300)->nullable();
            $table->timestampTz('out_at')->nullable();
            $table->jsonb('told')->default('[]');
            $table->timestampsTz();
            $table->index(['centre_id', 'stage', 'service_on']);
        });
        DB::statement("create unique index one_serial_in_a_centre on centre_machines (centre_id, serial_plain) where serial_plain <> '' and stage <> 'gone'");
        DB::statement('create unique index one_machine_for_a_certificate on centre_machines (centre_id, setup_job_id) where setup_job_id is not null');

        Schema::create('machine_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('machine_id');
            $table->string('kind', 10);
            $table->string('words', 500)->default('');
            $table->text('actor')->comment('Locked: name');
            $table->uuid('job_id')->nullable();
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'machine_id', 'id']);
        });

        foreach (self::INSIDE as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
        }

        Schema::create('service_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 5001')->unique();
            $table->uuid('for_centre_id');
            $table->string('centre_name', 160);
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('vendor_branches')->restrictOnDelete();
            $table->uuid('machine_id')->comment('In the list of the centre');
            $table->uuid('asked_by')->comment('The vendor never sees who');
            $table->uuid('answered_by')->nullable();
            $table->string('kind', 8);
            $table->string('product', 160);
            $table->string('sent_serial', 60)->nullable();
            $table->boolean('radiation');
            $table->boolean('keeps_data');
            $table->date('warranty_until')->nullable();
            $table->string('asked_words', 500);
            $table->text('door')->comment('Locked');
            $table->string('stage', 9)->default('asked')->comment('asked, priced, agreed, planned, unsafe, away, done, refused or cancelled');
            $table->timestampTz('answer_by');
            $table->unsignedBigInteger('price_cents')->nullable();
            $table->unsignedBigInteger('vat_cents')->nullable();
            $table->string('price_words', 300)->nullable();
            $table->date('price_until')->nullable();
            $table->string('reason', 300)->nullable();
            $table->foreignUuid('technician_id')->nullable()->constrained('crew_members')->restrictOnDelete();
            $table->date('day')->nullable();
            $table->text('code')->nullable()->comment('Locked');
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->string('serial', 60)->nullable();
            $table->jsonb('checks')->default('{}');
            $table->string('reading', 200)->nullable();
            $table->string('words', 500)->nullable()->comment('What was done, or what is wrong');
            $table->date('next_on')->nullable();
            $table->boolean('erased')->nullable()->comment('Data of patients, before it went away');
            $table->timestampTz('away_at')->nullable();
            $table->text('worker')->nullable()->comment('Locked: name');
            $table->text('signer')->nullable()->comment('Locked: name');
            $table->string('proof', 6)->nullable();
            $table->string('problem', 300)->nullable();
            $table->boolean('photo')->default(false);
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->jsonb('told')->default('[]');
            $table->timestampsTz();
            $table->index(['for_centre_id', 'created_at']);
            $table->index(['vendor_id', 'stage']);
            $table->index(['technician_id', 'stage']);
        });
        DB::statement("create unique index one_open_job_for_a_machine on service_jobs (machine_id) where stage not in ('done', 'refused', 'cancelled')");

        Schema::create('loan_machines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('serial', 60);
            $table->string('serial_plain', 60);
            $table->boolean('radiation')->default(false);
            $table->boolean('keeps_data')->default(false);
            $table->unsignedBigInteger('value_cents');
            $table->date('good_until')->comment('Next service or test');
            $table->string('stage', 6)->default('home')->comment('home, away, repair or gone');
            $table->timestampsTz();
            $table->unique(['vendor_id', 'serial_plain']);
        });

        Schema::create('loans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 7001')->unique();
            $table->foreignUuid('loan_machine_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('service_job_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->uuid('for_centre_id');
            $table->string('stage', 9)->default('offered')->comment('offered, agreed, out, back, lost, no or cancelled');
            $table->unsignedBigInteger('value_cents');
            $table->text('terms')->comment('As they were on the day of the yes');
            $table->date('due_on');
            $table->uuid('agreed_by')->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->foreignUuid('crew_id')->nullable()->constrained('crew_members')->restrictOnDelete();
            $table->date('day')->nullable();
            $table->text('code')->nullable()->comment('Locked');
            $table->unsignedSmallInteger('code_tries')->default(0);
            foreach (['out', 'back'] as $way) {
                $table->timestampTz("{$way}_at")->nullable();
                $table->string("{$way}_state", 10)->nullable();
                $table->string("{$way}_words", 300)->nullable();
                $table->text("{$way}_by")->nullable()->comment('Locked: name of the vendor side');
                $table->text("{$way}_signer")->nullable()->comment('Locked: name of the centre side');
                $table->string("{$way}_proof", 6)->nullable();
                $table->boolean("{$way}_photo")->default(false);
            }
            $table->boolean('erased')->nullable();
            $table->jsonb('told')->default('[]');
            $table->timestampsTz();
            $table->index(['for_centre_id', 'stage']);
            $table->index(['vendor_id', 'stage', 'due_on']);
            $table->index(['crew_id', 'stage']);
        });
        DB::statement("create unique index one_loan_of_a_machine on loans (loan_machine_id) where stage in ('offered', 'agreed', 'out')");

        Schema::create('quotes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 3001')->unique();
            $table->uuid('ask_id')->comment('The same question to more than one vendor');
            $table->uuid('for_centre_id');
            $table->string('centre_name', 160);
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->uuid('asked_by')->comment('The vendor never sees who');
            $table->string('need', 500);
            $table->text('delivery')->comment('Locked');
            $table->foreignUuid('owner_id')->nullable()->constrained('vendor_members')->restrictOnDelete();
            $table->foreignUuid('sent_by')->nullable()->constrained('vendor_members')->restrictOnDelete();
            $table->string('stage', 9)->default('asked')->comment('asked, check, sent, accepted, no, declined, withdrawn or ended');
            $table->unsignedSmallInteger('version')->default(0);
            $table->unsignedBigInteger('total_cents')->nullable();
            $table->unsignedBigInteger('vat_cents')->nullable();
            $table->unsignedSmallInteger('days')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('words', 500)->nullable();
            $table->string('reason', 300)->nullable();
            $table->foreignUuid('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampTz('answer_by');
            $table->timestampTz('sent_at')->nullable();
            $table->jsonb('told')->default('[]');
            $table->timestampsTz();
            $table->index(['for_centre_id', 'created_at']);
            $table->index(['vendor_id', 'stage']);
        });

        Schema::create('quote_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('quote_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->foreignUuid('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('unit', 60);
            $table->unsignedSmallInteger('amount');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('store_cents')->comment('In the store on that day');
            $table->unique(['quote_id', 'version', 'product_id']);
        });

        DB::statement('revoke update, delete, truncate on machine_lines from bwm_app');
        DB::statement('revoke update, delete, truncate on quote_lines from bwm_app');

        foreach (['centre_machines', 'service_jobs', 'loan_machines', 'loans', 'quotes'] as $table) {
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['quote_lines', 'quotes', 'loans', 'loan_machines', 'service_jobs', ...array_reverse(self::INSIDE)]);
        Schema::table('order_returns', fn (Blueprint $table) => $table->dropColumn(['collector_id', 'day', 'code', 'code_tries', 'taken_at', 'taken_by', 'given_by', 'taken_proof', 'taken_state', 'taken_words', 'taken_photo', 'looked_at', 'looked_by', 'looked', 'looked_words', 'goes_to', 'credit_note']));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn('sales_discount'));
    }
};
