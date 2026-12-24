<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ONE_VISIT = ['staff_member_id' => 'one_visit_per_person', 'room_id' => 'one_visit_per_room', 'patient_id' => 'one_visit_per_patient'];

    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $table) => $table->boolean('walk_in')->default(false)->comment('Came without an appointment: takes no time in the diary'));
        $this->oneVisit(' and not walk_in');

        Schema::create('queue_places', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->date('day');
            $table->unsignedSmallInteger('number');
            $table->timestampTz('due_at')->comment('Whose turn: the booked time, or when the person came');
            $table->unsignedTinyInteger('urgency')->default(2)->comment('0 now, 1 soon, 2 normal');
            $table->text('urgent_because')->nullable()->comment('Locked');
            $table->boolean('anyone')->default(false)->comment('Whoever is free first may call');
            $table->uuid('room_id')->nullable();
            $table->timestampTz('called_at')->nullable();
            $table->unsignedTinyInteger('skipped')->default(0)->comment('Called and not there');
            $table->boolean('by_patient')->default(false)->comment('Checked in on the phone');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'visit_id']);
            $table->unique(['centre_id', 'day', 'number']);
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('rooms')->restrictOnDelete();
        });
        (new CentreSeparation(DB::connection()))->protect('queue_places');

        // Directory: a television is nobody, so it is found by its own word. It holds no data of patients.
        Schema::create('waiting_screens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('for_centre_id')->nullable()->index();
            $table->string('name', 60)->nullable();
            $table->char('word_mark', 64)->unique();
            $table->char('code_mark', 64)->nullable()->index();
            $table->timestampTz('code_ends_at')->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiting_screens');
        Schema::dropIfExists('queue_places');
        $this->oneVisit('');
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn('walk_in'));
    }

    private function oneVisit(string $also): void
    {
        foreach (self::ONE_VISIT as $column => $name) {
            DB::statement("alter table visits drop constraint {$name}");
            DB::statement("alter table visits add constraint {$name} exclude using gist (centre_id with =, {$column} with =, tstzrange(starts_at, ends_at) with &&) where (state not in ('cancelled', 'missed'){$also})");
        }
    }
};
