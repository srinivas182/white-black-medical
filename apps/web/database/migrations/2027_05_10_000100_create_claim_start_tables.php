<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Each time a claim goes out and what came first, own checks of a centre, and which centre may send real claims. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_tries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->unsignedSmallInteger('number')->comment('1 is the first time');
            $table->string('way', 4)->comment('link or hand');
            $table->text('facts')->comment('Locked. Which medical aid and services, and what was missing. No patient and no illness');
            $table->timestampTz('left_at');
            $table->string('result', 7)->nullable()->comment('The first thing that came back. stopped: it was our own mistake, and counts for nothing');
            $table->text('reason')->nullable()->comment('Locked. In the words of the medical aid');
            $table->timestampTz('ended_at')->nullable();
            $table->unique(['centre_id', 'claim_id', 'number']);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'left_at']);
            $table->index(['centre_id', 'ended_at']);
        });

        Schema::create('own_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->text('scheme')->nullable()->comment('Locked. Null: every medical aid');
            $table->uuid('service_id')->nullable()->comment('Null: every service');
            $table->string('what', 12);
            $table->unsignedInteger('number')->nullable()->comment('Days, or cents');
            $table->text('words')->comment('Locked. What to do about it');
            $table->string('state', 5)->default('draft')->comment('draft, on or off');
            $table->uuid('made_by');
            $table->uuid('on_by')->nullable();
            $table->timestampTz('on_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->uuid('key');
            $table->timestampsTz(6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'service_id'])->references(['centre_id', 'id'])->on('services');
            $table->index(['centre_id', 'state']);
        });

        // HQ. Each yes and each stop stays.
        Schema::create('claim_opens', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('for_centre_id')->constrained('centres')->cascadeOnDelete();
            $table->boolean('open');
            $table->string('agreed', 80)->default('')->comment('Who of the centre said yes, also that HQ sees how many claims go well');
            $table->string('words', 200)->default('');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['for_centre_id', 'id']);
        });

        Schema::create('claim_needs', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->primary()->constrained('centres')->cascadeOnDelete();
            $table->string('service', 40);
            $table->jsonb('needs');
            $table->jsonb('numbers')->comment('How many claims. No patient, no money');
            $table->timestampTz('counted_at');
        });

        Schema::create('claim_nights', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->jsonb('numbers');
            $table->jsonb('schemes');
            $table->jsonb('weeks');
            $table->timestampTz('counted_at');
        });

        Schema::create('claim_limits', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 10);
            $table->unsignedInteger('value')->nullable()->comment('Of 100, or how many centres. Null: taken out');
            $table->string('source', 200);
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
        });

        array_map((new CentreSeparation(DB::connection()))->protect(...), ['claim_tries', 'own_checks']);
        DB::statement('revoke update, delete, truncate on claim_tries from bwm_app');
        DB::statement('grant update (result, reason, ended_at) on claim_tries to bwm_app');
        DB::statement('revoke delete, truncate on own_checks from bwm_app');
        DB::statement('grant select, insert on claim_opens, claim_limits to bwm_app');
        DB::statement('revoke update, delete, truncate on claim_opens, claim_limits from bwm_app');
        DB::statement('grant select, insert, update, delete on claim_needs, claim_nights to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['claim_limits', 'claim_nights', 'claim_needs', 'claim_opens', 'own_checks', 'claim_tries']);
    }
};
