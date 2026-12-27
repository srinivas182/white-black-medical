<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Patients ask for the next prescription, and a pharmacy says where the medicine is. The prescription itself never changes. */
return new class extends Migration
{
    private const array TABLES = ['repeat_asks', 'repeat_calls', 'script_parcels', 'script_parcel_lines'];

    public function up(): void
    {
        Schema::create('repeat_asks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('prescription_id');
            $table->text('lines')->comment('Locked: which medicines of it');
            $table->text('words')->nullable()->comment('Locked: what has changed since');
            $table->string('state', 4)->default('open')->comment('open, yes, no, come or off');
            $table->text('answer')->nullable()->comment('Locked');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->uuid('new_id')->nullable()->comment('Yes is only a new signed prescription');
            $table->timestampTz('due_at');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions');
            $table->index(['centre_id', 'state', 'created_at']);
        });

        // One reminder for each day on which something is due.
        Schema::create('repeat_calls', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('prescription_id');
            $table->date('due_on');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'prescription_id', 'due_on']);
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions');
        });

        Schema::create('script_parcels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('prescription_id');
            $table->string('state', 5)->default('ready')->comment('ready, sent, miss, done or back');
            $table->string('way', 7)->default('counter')->comment('counter or home');
            $table->text('items')->comment('Locked: line and amount');
            $table->text('who')->comment('Locked: pharmacy, pharmacist, registration, phone, remark');
            $table->boolean('cold')->default(false);
            $table->date('day')->comment('When it was made ready');
            $table->date('due_on')->nullable();
            $table->boolean('in_time')->nullable()->comment('Ready before the last pack was empty. Null: nobody can say');
            $table->text('code')->comment('Locked: only the patient sees it');
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->text('receiver')->nullable()->comment('Locked: whom the patient named');
            $table->text('bringer')->nullable()->comment('Locked: who brings it');
            $table->text('carry')->nullable()->comment('Locked: code on the outside');
            $table->text('taker')->nullable()->comment('Locked: who took it');
            $table->text('no_code')->nullable()->comment('Locked: why without the code');
            $table->text('why')->nullable()->comment('Locked: why it went back');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('nudged_at')->nullable();
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions');
            $table->index(['centre_id', 'state', 'created_at']);
            $table->index(['centre_id', 'prescription_id', 'state']);
        });

        Schema::create('script_parcel_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('parcel_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'parcel_id'])->references(['centre_id', 'id'])->on('script_parcels');
            $table->index(['centre_id', 'parcel_id', 'id']);
        });

        // Whoever carries it has another code than the pharmacy and the patient. No name stands here.
        Schema::create('script_parcel_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('parcel_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::table('shelf_gives', fn (Blueprint $table) => $table->text('early')->nullable()->comment('Locked: why before the day that the doctor wrote'));

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on repeat_calls, script_parcel_lines from bwm_app');
    }

    public function down(): void
    {
        Schema::table('shelf_gives', fn (Blueprint $table) => $table->dropColumn('early'));
        array_map(Schema::dropIfExists(...), ['script_parcel_links', ...array_reverse(self::TABLES)]);
    }
};
