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
        // Apart from work_hours: the program before this one would book people into the building in these hours.
        Schema::create('online_hours', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->unsignedSmallInteger('weekday');
            $table->time('starts');
            $table->time('ends');
            $table->index(['centre_id', 'staff_member_id', 'weekday']);
        });

        Schema::create('online_doctors', function (Blueprint $table): void {
            $table->uuid('staff_member_id')->primary();
            $table->uuid('centre_id');
            $table->boolean('usual_too')->default(true)->comment('Online visits also in the normal working hours');
            $table->uuid('now_service_id')->nullable();
            $table->timestampTz('now_until')->nullable()->comment('Available now, until');
            $table->timestampTz('now_seen_at')->nullable()->comment('Last sign of life. Silent for some minutes: not available');
            $table->timestampsTz();
            $table->index('centre_id');
        });

        Schema::table('services', fn (Blueprint $table) => $table->jsonb('ways')->nullable()->comment('Of an online visit: video, voice, chat. Empty: all'));
        Schema::table('visits', fn (Blueprint $table) => $table->boolean('at_once')->default(false)->comment('Taken by a patient while the doctor was available now'));
        Schema::table('booking_places', fn (Blueprint $table) => $table->timestampTz('now_until')->nullable()->comment('Somebody is probably available. The centre itself knows for sure'));

        Schema::create('package_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->uuid('service_id');
            $table->unsignedSmallInteger('visits');
            $table->boolean('open')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('patient_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('package_offer_id');
            $table->uuid('service_id');
            $table->uuid('bill_id');
            $table->text('name')->comment('Locked: a service can say something about health');
            $table->unsignedSmallInteger('visits');
            $table->unsignedInteger('price_cents')->comment('Of one visit, on the day it was bought');
            $table->timestampTz('asked_back_at')->nullable();
            $table->timestampTz('ended_at')->nullable()->comment('The rest was given back, or it was never paid');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'bill_id']);
            $table->index(['centre_id', 'patient_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete();
        });

        Schema::create('package_uses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_package_id');
            $table->uuid('visit_id');
            $table->uuid('taken_by');
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('undone_by')->nullable();
            $table->text('undone_why')->nullable();
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'patient_package_id']);
            $table->foreign(['centre_id', 'patient_package_id'])->references(['centre_id', 'id'])->on('patient_packages')->restrictOnDelete();
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
        });
        DB::statement('create unique index one_use_per_visit on package_uses (centre_id, visit_id) where undone_at is null');

        array_map((new CentreSeparation(DB::connection()))->protect(...), ['online_hours', 'online_doctors', 'package_offers', 'patient_packages', 'package_uses']);

        DB::statement('revoke delete, truncate on patient_packages, package_uses from bwm_app');
    }

    public function down(): void
    {
        foreach (['package_uses', 'patient_packages', 'package_offers', 'online_doctors', 'online_hours'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('booking_places', fn (Blueprint $table) => $table->dropColumn('now_until'));
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('at_once'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('ways'));
    }
};
