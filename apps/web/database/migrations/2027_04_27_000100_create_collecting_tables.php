<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Samples taken at a home, bags that change hands, and results that another laboratory sends on paper. */
return new class extends Migration
{
    private const array TABLES = ['lab_pickups', 'lab_pickup_lines', 'lab_limits', 'lab_hands', 'lab_papers'];

    public function up(): void
    {
        $own = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('lab_pickups', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('patient_id');
            $table->uuid('staff_member_id');
            $table->date('day');
            $table->string('from', 5)->comment('Time of the centre');
            $table->string('until', 5);
            $table->string('state', 6)->default('plan')->comment('plan, way, door, done, away, no, cannot or off');
            $table->text('about')->comment('Locked: address, what to know before, who opens');
            $table->text('why')->nullable()->comment('Locked: why it did not work, or why some tubes are missing');
            $table->text('wish')->nullable()->comment('Locked: the patient asks for another day');
            $table->timestampTz('way_at')->nullable();
            $table->timestampTz('door_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->boolean('in_time')->nullable()->comment('At the door inside the promised time');
            $table->unsignedSmallInteger('tubes')->default(0);
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'state', 'day']);
            $table->index(['centre_id', 'staff_member_id', 'day']);
        });

        Schema::create('lab_pickup_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('pickup_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'pickup_id'])->references(['centre_id', 'id'])->on('lab_pickups');
            $table->index(['centre_id', 'pickup_id', 'id']);
        });

        Schema::create('lab_limits', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('lab_id');
            $table->string('keep', 6);
            $table->decimal('low', 5, 1);
            $table->decimal('high', 5, 1);
            $table->uuid('copied_by')->comment('Who compared it with the handbook');
            $table->date('copied_on');
            $table->timestampsTz();
            $table->unique(['centre_id', 'lab_id', 'keep']);
            $table->foreign(['centre_id', 'lab_id'])->references(['centre_id', 'id'])->on('lab_places');
        });

        Schema::create('lab_hands', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('bag_id');
            $table->uuid('key');
            $table->string('step', 5)->comment('out, carry or lab');
            $table->text('giver')->comment('Locked');
            $table->text('taker')->comment('Locked');
            $table->decimal('degrees', 5, 1)->nullable();
            $table->string('no_temp', 6)->nullable()->comment('Why nobody measured');
            $table->decimal('low', 5, 1)->nullable()->comment('The limits of that day');
            $table->decimal('high', 5, 1)->nullable();
            $table->string('warmth', 5)->comment('ok, warm, cold, free or blind');
            $table->uuid('by_id')->nullable()->comment('Null: somebody without an account');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'bag_id'])->references(['centre_id', 'id'])->on('lab_bags');
            $table->index(['centre_id', 'bag_id', 'id']);
        });

        Schema::create('lab_papers', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('result_id');
            $table->text('number')->comment('Locked: number of the report');
            $table->text('signed')->comment('Locked: who signed it at the other laboratory');
            $table->date('day');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'result_id']);
            $table->foreign(['centre_id', 'result_id'])->references(['centre_id', 'id'])->on('lab_results');
        });

        // The courier has another code than the laboratory, and sees no patient. No name stands here.
        Schema::create('lab_carry_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('bag_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::table('lab_bags', function (Blueprint $table): void {
            $table->text('carry')->nullable()->comment('Locked: code on the outside, for the courier');
            $table->string('watch', 4)->default('')->comment('open: too warm or too cold, and nobody has decided. seen: decided');
            $table->text('watch_words')->nullable()->comment('Locked: what the laboratory said');
            $table->uuid('watch_by')->nullable();
            $table->timestampTz('watch_at')->nullable();
        });

        Schema::table('lab_works', function (Blueprint $table): void {
            $table->boolean('outside')->default(false)->comment('Another laboratory did it, and somebody types it from the paper');
            $table->index(['centre_id', 'outside', 'state']);
        });

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on lab_pickup_lines, lab_hands, lab_papers from bwm_app');
    }

    public function down(): void
    {
        Schema::table('lab_works', fn (Blueprint $table) => $table->dropColumn('outside'));
        Schema::table('lab_bags', fn (Blueprint $table) => $table->dropColumn(['carry', 'watch', 'watch_words', 'watch_by', 'watch_at']));
        array_map(Schema::dropIfExists(...), ['lab_carry_links', ...array_reverse(self::TABLES)]);
    }
};
