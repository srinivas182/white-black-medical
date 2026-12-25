<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The yes of a patient. Outside the centres: it belongs to the patient, and it holds nothing about health. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_shares', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('person_id')->constrained('people')->restrictOnDelete();
            $table->uuid('for_centre_id')->nullable()->comment('Known when a centre asked, or when the code was used');
            $table->uuid('patient_id')->nullable()->comment('The file at this centre');
            $table->string('state', 10)->comment('asked, ready, open, ended or refused');
            $table->text('asked_by')->nullable()->comment('Locked');
            $table->string('reason', 20)->nullable();
            $table->jsonb('shows')->default('[]');
            $table->jsonb('hides')->default('[]')->comment('Centres that the patient leaves out. Never shown to the doctor');
            $table->unsignedSmallInteger('hours')->nullable();
            $table->char('code', 64)->nullable()->unique()->comment('Fingerprint only');
            $table->timestampTz('code_ends_at')->nullable();
            $table->text('opened_by')->nullable()->comment('Locked');
            $table->string('known_by', 20)->nullable()->comment('How the centre knew the person');
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->index(['account_id', 'state']);
            $table->index(['for_centre_id', 'patient_id', 'state']);
        });
        // One open question of a centre about one file.
        DB::statement("create unique index passport_shares_one_question on passport_shares (for_centre_id, patient_id) where state = 'asked'");

        Schema::create('passport_looks', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('share_id')->constrained('passport_shares')->restrictOnDelete();
            $table->uuid('staff_member_id');
            $table->text('name')->comment('Locked');
            $table->timestampTz('created_at');
            $table->index(['share_id', 'created_at']);
        });
        DB::statement('revoke delete, truncate on passport_shares from bwm_app');
        DB::statement('revoke update, delete, truncate on passport_looks from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['passport_looks', 'passport_shares']);
    }
};
