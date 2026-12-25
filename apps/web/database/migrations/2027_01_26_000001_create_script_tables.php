<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the law wants to read about the doctor on each prescription.
        Schema::create('prescribers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->text('details')->comment('Locked: qualification, registration number, practice number, account at the signature service');
            $table->timestampsTz();
            $table->unique(['centre_id', 'staff_member_id']);
        });

        Schema::create('prescriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->uuid('patient_id');
            $table->uuid('visit_id')->nullable();
            $table->uuid('staff_member_id');
            $table->text('document')->comment('Locked: exactly the text that was signed');
            $table->string('signed', 10)->comment('paper, service or practice');
            $table->text('seal')->nullable()->comment('Locked: signature, certificate and accreditation number');
            $table->text('code')->comment('Locked: what the patient shows at the pharmacy');
            $table->date('day');
            $table->date('present_until')->comment('The first time must be until this day');
            $table->date('ends_on')->comment('Nothing is given after this day');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->timestampTz('stopped_at')->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->string('stopped_because', 10)->nullable();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'patient_id', 'created_at']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Written by a pharmacy. Only added to: this list is what stops a second one.
        Schema::create('dispensings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('prescription_id');
            $table->unsignedSmallInteger('item')->comment('Place in the list, from 0');
            $table->text('details')->comment('Locked: how much, pharmacy, pharmacist, registration number, remark');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'prescription_id', 'item']);
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions')->restrictOnDelete();
        });

        // A pharmacist asks, the centre answers. Both stay.
        Schema::create('script_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('prescription_id');
            $table->text('details')->comment('Locked: words, pharmacy, pharmacist, phone');
            $table->text('answer')->nullable()->comment('Locked');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'prescription_id']);
            $table->index(['centre_id', 'answered_at']);
            $table->foreign(['centre_id', 'prescription_id'])->references(['centre_id', 'id'])->on('prescriptions')->restrictOnDelete();
        });

        // Directory: which centre a code belongs to. Only a fingerprint, no name and no medicine.
        Schema::create('script_codes', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('prescription_id');
            $table->timestampTz('ends_at')->index();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['prescribers', 'prescriptions', 'dispensings', 'script_questions']);
        DB::statement('revoke update, delete, truncate on prescriptions, dispensings, script_questions from bwm_app');
        // A signed prescription can only be stopped.
        DB::statement('grant update (stopped_at, stopped_by, stopped_because) on prescriptions to bwm_app');
        DB::statement('grant update (answer, answered_by, answered_at) on script_questions to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['script_codes', 'script_questions', 'dispensings', 'prescriptions', 'prescribers']);
    }
};
