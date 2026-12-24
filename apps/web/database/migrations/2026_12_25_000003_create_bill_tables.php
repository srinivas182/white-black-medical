<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['bill_settings', 'bills', 'bill_lines', 'payments', 'discount_requests'];

    public function up(): void
    {
        Schema::create('bill_settings', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->text('address')->nullable();
            $table->text('bank_details')->nullable()->comment('The own account of the centre, locked. Money never passes through us.');
            $table->unsignedSmallInteger('free_discount')->default(0)->comment('Hundredths of a percent that reception may give without asking');
            $table->timestampsTz();
        });

        Schema::create('bills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->uuid('corrects_id')->nullable()->comment('Filled: this is the credit note of that bill');
            $table->uuid('patient_id');
            $table->uuid('staff_member_id')->nullable()->comment('Who treated the patient');
            $table->string('payer', 20);
            $table->date('day');
            // Including VAT, below zero for a credit note.
            $table->integer('total_cents');
            $table->integer('vat_cents');
            $table->integer('discount_cents');
            $table->text('details')->comment('Locked: names, numbers and address as they were on this day');
            $table->uuid('key')->comment('Made by the screen, so a second tap never makes a second bill');
            $table->uuid('made_by');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'corrects_id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'day']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });
        Schema::table('bills', fn (Blueprint $table) => $table->foreign(['centre_id', 'corrects_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete());

        Schema::create('bill_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->uuid('service_id');
            $table->text('name')->comment('Locked: a service can say something about health');
            $table->smallInteger('quantity');
            $table->unsignedInteger('price_cents');
            $table->integer('discount_cents');
            $table->integer('amount_cents');
            $table->string('vat_kind', 10);
            $table->unsignedSmallInteger('vat_rate');
            $table->integer('vat_cents');
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete();
            $table->index(['centre_id', 'bill_id']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->unsignedInteger('number')->comment('The number of the receipt');
            $table->string('way', 20);
            $table->integer('amount_cents');
            $table->uuid('undoes_id')->nullable();
            $table->text('note')->nullable();
            $table->date('day');
            $table->uuid('key');
            $table->uuid('received_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'undoes_id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'day']);
            $table->index(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete();
        });

        Schema::create('discount_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->text('draft')->comment('Locked: the bill as it was asked for');
            $table->string('state', 10)->default('waiting');
            $table->uuid('key');
            $table->uuid('asked_by');
            $table->uuid('decided_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);

        // A finished bill and a payment are never changed. A mistake is corrected with a new line.
        DB::statement('revoke update, delete, truncate on bills, bill_lines, payments from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
