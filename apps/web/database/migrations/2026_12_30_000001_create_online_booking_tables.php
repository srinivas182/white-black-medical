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
        // Directory: what everybody may see, to find a centre.
        Schema::create('booking_places', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->string('town', 80);
            $table->boolean('open')->default(false)->index();
            $table->timestampsTz();
        });

        // Directory: which person of an account has a file at which centre. No names. The centre alone sees the file.
        Schema::create('care_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people')->cascadeOnDelete();
            $table->uuid('for_centre_id');
            $table->uuid('patient_id');
            $table->timestampTz('checked_at')->nullable()->comment('When the desk saw who it is');
            $table->boolean('sees_all')->default(false)->comment('The patient got a code at the desk: also visits that the desk booked');
            $table->timestampsTz();
            $table->unique(['person_id', 'for_centre_id']);
            $table->index(['for_centre_id', 'patient_id']);
        });

        Schema::create('connect_codes', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('patient_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::create('online_booking', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->boolean('open')->default(false);
            $table->string('phone', 30)->comment('For patients who are too late to change online');
            $table->unsignedSmallInteger('lead_hours')->default(2);
            $table->unsignedSmallInteger('days_ahead')->default(30);
            $table->unsignedSmallInteger('change_hours')->default(24);
            $table->jsonb('people');
            $table->timestampsTz();
        });
        Schema::table('services', fn (Blueprint $table) => $table->boolean('online')->default(false)->comment('Patients may book it themselves'));

        Schema::create('visit_forms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->text('health')->comment('Locked: medicines, allergies and more, in the words of the patient');
            $table->timestampsTz();
            $table->unique(['centre_id', 'visit_id']);
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
        });

        Schema::table('patients', function (Blueprint $table): void {
            $table->uuid('registered_by')->nullable()->change();
            $table->boolean('unchecked')->default(false)->comment('Made by the patient. Nobody at the desk has seen who it is');
            $table->text('typed_id')->nullable()->comment('Locked: the ID the patient typed, until the desk has checked it');
            $table->uuid('merged_into')->nullable()->comment('This was the same person as that file');
        });
        Schema::table('visits', function (Blueprint $table): void {
            $table->uuid('booked_by')->nullable()->change();
            $table->uuid('link_id')->nullable()->comment('Booked by the patient, through this link');
            $table->index(['centre_id', 'link_id']);
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('online_booking');
        $separation->protect('visit_forms');
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('link_id'));
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn(['unchecked', 'typed_id', 'merged_into']));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('online'));
        array_map(Schema::dropIfExists(...), ['visit_forms', 'online_booking', 'connect_codes', 'care_links', 'booking_places']);
    }
};
