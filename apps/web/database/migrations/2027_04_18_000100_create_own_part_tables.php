<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a patient was told before a visit, what the patient pays of a bill for a medical aid, and questions about a bill. */
return new class extends Migration
{
    private const array TABLES = ['visit_costs', 'own_parts', 'bill_talks'];

    public function up(): void
    {
        $separation = app(CentreSeparation::class);

        // As it stood on the screen of the patient. Nobody can change it later.
        Schema::create('visit_costs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->string('payer', 12);
            $table->string('kind', 6)->comment('cash, ask, enough, part, none or no');
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('least_cents');
            $table->unsignedInteger('most_cents');
            $table->date('said_on')->nullable()->comment('Day of the answer of the medical aid');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits');
            $table->index(['centre_id', 'visit_id', 'id']);
        });

        Schema::create('own_parts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->unsignedInteger('amount_cents')->comment('All that the patient pays of this bill, also what is paid already');
            $table->string('why', 8)->comment('See patient-money.json');
            $table->text('words')->nullable()->comment('Locked: for the patient');
            $table->uuid('set_by');
            $table->timestampTz('gone_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills');
            $table->index(['centre_id', 'bill_id']);
        });
        DB::statement('create unique index own_parts_one_for_each_bill on own_parts (centre_id, bill_id) where gone_at is null');

        Schema::create('bill_talks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->string('side', 7)->comment('patient or centre');
            $table->text('words')->comment('Locked');
            $table->text('name')->comment('Locked');
            $table->uuid('staff_id')->nullable();
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills');
            $table->index(['centre_id', 'bill_id', 'id']);
        });

        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke update, delete, truncate on visit_costs, bill_talks from bwm_app');
        DB::statement('revoke delete, truncate on own_parts from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
