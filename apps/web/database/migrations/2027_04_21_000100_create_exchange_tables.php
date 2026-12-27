<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Other systems that read here: who they are, which patients said yes, and every time that one asked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_systems', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('company', 120);
            $table->string('why', 200);
            $table->string('contact', 160);
            $table->jsonb('kinds');
            $table->date('until');
            $table->date('agreed_on')->comment('Day of the written agreement');
            $table->string('state', 7)->comment('on or stopped');
            $table->string('key_name', 40);
            $table->string('key_print', 64)->comment('Fingerprint. The key itself is shown once and never kept');
            $table->timestampTz('key_at');
            $table->uuid('made_by');
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_why', 200)->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key_name']);
        });

        Schema::create('exchange_yeses', function (Blueprint $table): void {
            $table->uuid('id')->primary()->comment('The outside system knows the patient by this number only');
            $table->uuid('centre_id');
            $table->uuid('system_id');
            $table->uuid('patient_id');
            $table->uuid('link_id')->nullable()->comment('Said in the own account. Without this link the yes does not count');
            $table->jsonb('kinds');
            $table->string('way', 5)->comment('app, paper or here');
            $table->uuid('made_by')->nullable();
            $table->date('until');
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_by', 7)->nullable()->comment('patient or centre');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'system_id'])->references(['centre_id', 'id'])->on('exchange_systems');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'patient_id']);
        });
        DB::statement('create unique index exchange_yeses_one on exchange_yeses (centre_id, system_id, patient_id) where ended_at is null');

        Schema::create('exchange_calls', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('system_id');
            $table->uuid('yes_id')->nullable();
            $table->string('what', 20)->comment('key, or the kind of data');
            $table->string('result', 7)->comment('read or refused');
            $table->string('why', 60)->nullable();
            $table->unsignedInteger('many');
            $table->unsignedInteger('ms');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'system_id'])->references(['centre_id', 'id'])->on('exchange_systems');
            $table->index(['centre_id', 'created_at']);
            $table->index(['centre_id', 'system_id', 'id']);
            $table->index(['centre_id', 'yes_id', 'id']);
        });

        // HQ reads this. Nothing about a person, and no name of a system, may ever stand here.
        Schema::create('exchange_states', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->unsignedInteger('systems')->default(0);
            $table->date('day');
            $table->unsignedInteger('answered')->default(0);
            $table->unsignedInteger('refused')->default(0);
            $table->unsignedInteger('slow')->default(0);
            $table->timestampTz('worked_at')->nullable();
        });

        array_map(app(CentreSeparation::class)->protect(...), ['exchange_systems', 'exchange_yeses', 'exchange_calls']);
        DB::statement('revoke delete, truncate on exchange_systems, exchange_yeses from bwm_app');
        DB::statement('revoke update, delete, truncate on exchange_calls from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['exchange_states', 'exchange_calls', 'exchange_yeses', 'exchange_systems']);
    }
};
