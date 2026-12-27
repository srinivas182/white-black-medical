<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What goes to the medical aids and comes back, and for HQ only if the link of a centre works. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary()->comment('Also the key at the service, so nothing goes out twice');
            $table->uuid('centre_id');
            $table->string('kind', 4)->comment('ask or send');
            $table->uuid('patient_id');
            $table->uuid('claim_id')->nullable();
            $table->string('state', 7)->default('waiting')->comment('waiting, done, refused, lost or stopped');
            $table->string('why', 7)->comment('booked, morning or tap');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('next_at');
            $table->string('note', 200)->nullable()->comment('Why there is no answer yet. Never from the service, never about a person');
            $table->text('answer')->nullable()->comment('Locked');
            $table->uuid('asked_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'state', 'next_at']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'created_at']);
        });
        // One claim is on its way only once, and one patient is asked about only once at a time.
        DB::statement("create unique index link_jobs_one_claim on link_jobs (centre_id, claim_id) where kind = 'send' and state in ('waiting', 'lost')");
        DB::statement("create unique index link_jobs_one_question on link_jobs (centre_id, patient_id) where kind = 'ask' and state = 'waiting'");

        Schema::create('link_calls', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('job_id');
            $table->string('what', 6)->comment('ask, send or status');
            $table->string('result', 6)->comment('yes, no, new: it never arrived, silent or failed');
            $table->unsignedInteger('ms');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'job_id'])->references(['centre_id', 'id'])->on('link_jobs');
            $table->index(['centre_id', 'id']);
            $table->index(['centre_id', 'job_id', 'id']);
        });

        // HQ reads this. Nothing about a person may ever stand here.
        Schema::create('claim_links', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->string('service', 40);
            $table->string('state', 5)->comment('works, down or off');
            $table->timestampTz('worked_at')->nullable();
            $table->timestampTz('down_since')->nullable();
            $table->unsignedInteger('waiting')->default(0);
            $table->unsignedInteger('lost')->default(0);
            $table->timestampsTz();
        });

        // The program before this one always fills it. Now the program itself can ask, and then nobody did.
        DB::statement('alter table benefit_checks alter column asked_by drop not null');

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['link_jobs', 'link_calls']);
        DB::statement('revoke delete, truncate on link_jobs from bwm_app');
        DB::statement('revoke update, delete, truncate on link_calls from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['claim_links', 'link_calls', 'link_jobs']);
    }
};
