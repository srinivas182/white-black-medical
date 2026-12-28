<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Trials of a switch, its certificate, which medical aids are open, and what another system says about a claim. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('switch_trials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('service', 30);
            $table->string('version', 40)->comment('Of the program');
            $table->unsignedSmallInteger('cases');
            $table->unsignedSmallInteger('good');
            $table->jsonb('body')->comment('Each case with what was sent and what came. Only made-up people');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['service', 'created_at']);
        });

        Schema::create('switch_certificates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('service', 30);
            $table->string('person', 80)->comment('Who said yes at the switch');
            $table->string('number', 60);
            $table->date('day');
            $table->date('until')->nullable();
            $table->foreignUuid('trial_id')->constrained('switch_trials');
            $table->string('by', 120);
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_by', 120)->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
            $table->index(['service', 'stopped_at']);
        });

        Schema::create('switch_aids', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('service', 30);
            $table->string('scheme', 80);
            $table->string('plain', 80)->comment('Small letters and numbers only, so that it is found however it is typed');
            $table->string('by', 120);
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_by', 120)->nullable();
            $table->string('why', 200)->nullable();
            $table->timestampsTz();
        });

        Schema::create('claim_sides', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->string('kind', 7)->comment('What the other system says: a key of claim-trial.json');
            $table->bigInteger('cents');
            $table->string('our_kind', 7);
            $table->bigInteger('our_cents');
            $table->string('reason', 6)->nullable()->comment('Null: the same');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'claim_id', 'id']);
        });

        (new CentreSeparation(DB::connection()))->protect('claim_sides');
        DB::statement('create unique index switch_aids_open on switch_aids (service, plain) where stopped_at is null');
        DB::statement('grant select, insert on switch_trials to bwm_app');
        DB::statement('grant select, insert, update on switch_certificates, switch_aids to bwm_app');
        DB::statement('revoke update, delete, truncate on switch_trials, claim_sides from bwm_app');
        DB::statement('revoke delete, truncate on switch_certificates, switch_aids from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['claim_sides', 'switch_aids', 'switch_certificates', 'switch_trials']);
    }
};
