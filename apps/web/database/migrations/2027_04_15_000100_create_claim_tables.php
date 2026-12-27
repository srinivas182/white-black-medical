<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Claims for the medical aid: what the centre fills in once, what a patient agreed to, the answer of the medical aid, and one claim for each bill. */
return new class extends Migration
{
    private const array TABLES = ['claim_setups', 'claim_services', 'code_lists', 'claim_people', 'benefit_checks', 'claims', 'claim_lines'];

    public function up(): void
    {
        Schema::create('claim_setups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id')->unique();
            $table->text('numbers')->nullable()->comment('Locked. Practice number of the centre, and practice and registration number of each person');
            $table->timestampsTz();
        });

        Schema::create('claim_services', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('service_id');
            $table->string('code', 20)->default('')->comment('Typed by the centre. We deliver no codes');
            $table->boolean('auth')->default(false)->comment('The medical aid has to say yes before');
            $table->boolean('referral')->default(false)->comment('Another doctor has to send the patient');
            $table->timestampsTz();
            $table->unique(['centre_id', 'service_id']);
            $table->foreign(['centre_id', 'service_id'])->references(['centre_id', 'id'])->on('services');
        });

        Schema::create('code_lists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('title', 100);
            $table->string('source', 300)->comment('Where it comes from, and why the centre may use it');
            $table->string('path', 200)->comment('One line for each code, packed');
            $table->unsignedInteger('rows');
            $table->jsonb('columns')->comment('Which columns were understood');
            $table->jsonb('sample')->comment('The first lines, to look at');
            $table->string('state', 6)->default('look')->comment('look, on or old');
            $table->uuid('loaded_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'state']);
        });

        Schema::create('claim_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->text('member')->nullable()->comment('Locked. Surname and initials of the main member');
            $table->boolean('agreed')->nullable()->comment('The code of the illness may go to the medical aid');
            $table->date('agreed_on')->nullable();
            $table->string('agreed_way', 6)->nullable();
            $table->uuid('agreed_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'patient_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
        });

        Schema::create('benefit_checks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->date('day');
            $table->string('way', 6);
            $table->string('active', 8);
            $table->string('left_over', 8);
            $table->unsignedBigInteger('cents')->nullable();
            $table->text('words')->nullable()->comment('Locked. Reference and what was said');
            $table->text('member')->comment('Locked. The membership that was asked about');
            $table->uuid('asked_by');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'patient_id', 'id']);
        });

        Schema::create('claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->uuid('patient_id');
            $table->uuid('person_id')->nullable()->comment('Who treated');
            $table->uuid('visit_id')->nullable();
            $table->date('day')->comment('Day of the treatment');
            $table->date('until')->comment('Last day on which it can be sent');
            $table->string('state', 6)->default('open')->comment('open, ready, given, closed, or gone: the bill was cancelled');
            $table->text('codes')->nullable()->comment('Locked. Confirmed by the person who treated');
            $table->uuid('confirmed_by')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->text('question')->nullable()->comment('Locked. For the person who treated');
            $table->text('extra')->nullable()->comment('Locked. Number of the yes, until when, and who sent the patient');
            $table->jsonb('looked')->default('[]')->comment('What somebody has looked at and found right');
            $table->text('packet')->nullable()->comment('Locked. Everything that stands on the claim, as it was when it was finished');
            $table->uuid('ready_by')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('first_ready_at')->nullable();
            $table->text('given')->nullable()->comment('Locked. How it was sent by hand, when, and its reference');
            $table->date('back_until')->nullable()->comment('Sent back by the medical aid: to be repaired until this day');
            $table->string('closed', 5)->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'state', 'until']);
            $table->index(['centre_id', 'patient_id', 'day']);
        });

        Schema::create('claim_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'claim_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on claim_setups, code_lists, claim_people, claims from bwm_app');
        DB::statement('revoke update, delete, truncate on benefit_checks, claim_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
