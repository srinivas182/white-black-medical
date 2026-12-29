<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ambulance services that work for many centres, and what a centre asks them for. Everything about a patient stands inside the centre. */
return new class extends Migration
{
    /** Table inside a centre, and what may still change in it. */
    private const array TABLES = [
        'ambulance_links' => 'service_id, licence_until, state, ended_by, ended_at',
        'ambulance_places' => 'off_by, off_at',
        'ambulance_asks' => 'state, service_id, team_id, team_name, come_at, ended_at, ended_why',
        'ambulance_steps' => null,
    ];

    public function up(): void
    {
        // The three tables of a service itself. No patient and no centre stands in them.
        Schema::create('ambulance_services', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('phone', 30)->comment('Of the control room. Centres call it');
            $table->timestampsTz();
        });

        Schema::create('ambulance_teams', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_id')->constrained('ambulance_services');
            $table->string('name', 60);
            $table->string('level', 14);
            $table->jsonb('can');
            $table->boolean('on')->default(false)->comment('Works now');
            $table->uuid('busy_for')->nullable()->comment('The trip that it is on. Only a number');
            $table->decimal('lat', 8, 5)->nullable();
            $table->decimal('long', 8, 5)->nullable();
            $table->timestampTz('spot_at')->nullable();
            $table->boolean('gone')->default(false);
            $table->timestampsTz();
        });

        Schema::create('ambulance_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_id')->constrained('ambulance_services');
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->text('name')->comment('Locked');
            $table->text('phone')->comment('Locked');
            $table->string('role', 4)->comment('room or crew');
            $table->foreignUuid('team_id')->nullable()->constrained('ambulance_teams');
            $table->string('state', 7)->comment('invited, active or stopped');
            $table->timestampTz('invited_at');
            $table->timestampsTz();
            $table->unique(['service_id', 'account_id']);
        });

        Schema::create('ambulance_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->uuid('service_id')->nullable()->comment('Null: nobody of the service has come yet');
            $table->string('name', 120);
            $table->text('person')->comment('Locked. Who was invited');
            $table->text('phone')->comment('Locked');
            $table->date('licence_until')->comment('As the centre has seen it on paper');
            $table->string('state', 7)->comment('invited, on or stopped');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
        });
        DB::statement("create unique index ambulance_links_once on ambulance_links (centre_id, service_id) where state = 'on'");

        // Only so that somebody can find the invitation after sign-in, and a service its centres. No name may ever stand here.
        Schema::create('ambulance_doors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('link_id')->unique();
            $table->uuid('for_centre_id');
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->foreignUuid('service_id')->nullable()->constrained('ambulance_services');
            $table->timestampTz('created_at');
            $table->index('service_id');
        });

        Schema::create('ambulance_places', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->string('name', 80);
            $table->string('address', 200);
            $table->decimal('lat', 8, 5)->nullable();
            $table->decimal('long', 8, 5)->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
        });

        Schema::create('ambulance_asks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->unsignedInteger('number');
            $table->uuid('patient_id')->nullable();
            $table->text('who')->comment('Locked. Name and birth date or age');
            $table->text('words')->comment('Locked. What the crew has to know');
            $table->text('call')->comment('Locked. Whom the crew calls');
            $table->text('from_place')->comment('Locked. It can be the home of the patient');
            $table->text('to_place')->comment('Locked');
            $table->string('level', 14);
            $table->jsonb('can');
            $table->timestampTz('for_at')->nullable()->comment('Null: as soon as possible');
            $table->string('state', 7)->comment('asked, taken, way, there, left, arrived, handed or off');
            $table->uuid('service_id')->nullable();
            $table->uuid('team_id')->nullable();
            $table->string('team_name', 60)->nullable();
            $table->timestampTz('come_at')->nullable()->comment('As the service typed it');
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_why', 8)->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        Schema::create('ambulance_steps', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('ask_id');
            $table->string('kind', 7);
            $table->string('side', 7)->comment('centre or service');
            $table->text('by')->comment('Locked. A name, because people of the service have no file here');
            $table->uuid('service_id')->nullable();
            $table->text('words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'ask_id'])->references(['centre_id', 'id'])->on('ambulance_asks')->restrictOnDelete();
            $table->index(['centre_id', 'ask_id']);
        });

        // Which service was asked. Only numbers, so a service finds its work without looking into each centre.
        Schema::create('ambulance_sends', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('ask_id');
            $table->foreignUuid('service_id')->constrained('ambulance_services');
            $table->uuid('for_centre_id');
            $table->string('state', 5)->comment('open, no, taken, gone or ended');
            $table->timestampTz('created_at');
            $table->unique(['ask_id', 'service_id']);
            $table->index(['service_id', 'state']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        foreach (['ambulance_sends', 'ambulance_steps', 'ambulance_asks', 'ambulance_places', 'ambulance_doors', 'ambulance_links', 'ambulance_people', 'ambulance_teams', 'ambulance_services'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
