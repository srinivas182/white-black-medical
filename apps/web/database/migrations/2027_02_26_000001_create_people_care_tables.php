<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Counsellor, births and home visits. Notes of a counsellor have a second lock in the database itself: see seal(). */
return new class extends Migration
{
    private const array TABLES = ['counsel_rooms', 'counsel_doors', 'counsel_notes', 'counsel_safety', 'counsel_looks', 'births', 'birth_babies', 'birth_checks', 'rounds', 'round_lines'];

    public function up(): void
    {
        $file = function (Blueprint $table, bool $patient = true): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);

            if ($patient) {
                $table->uuid('patient_id');
                $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
                $table->index(['centre_id', 'patient_id']);
            }
        };

        // That talks take place is no secret for the care team. What about, is.
        Schema::create('counsel_rooms', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('counsellor_id');
            $table->string('state', 5)->default('on')->comment('on or ended');
            $table->text('agreed')->comment('Locked: who said yes, and why somebody else');
            $table->date('contact_on')->nullable()->comment('Somebody has to talk with the patient until this day');
            $table->uuid('safety_id')->nullable()->comment('The safety plan that counts now');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'counsellor_id', 'state']);
        });
        DB::statement("create unique index counsel_rooms_one on counsel_rooms (centre_id, patient_id, counsellor_id) where state = 'on'");

        Schema::create('counsel_doors', function (Blueprint $table) use ($file): void {
            $file($table, false);
            $table->uuid('room_id');
            $table->uuid('staff_member_id')->comment('May read');
            $table->date('until_on');
            $table->text('yes')->comment('Locked: how the patient said yes');
            $table->uuid('opened_by');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('counsel_rooms');
            $table->index(['centre_id', 'room_id']);
        });

        Schema::create('counsel_notes', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('room_id');
            $table->string('kind', 7)->comment('talk or contact');
            $table->date('day');
            $table->text('body')->comment('Locked');
            $table->uuid('written_by');
            $table->uuid('corrects_id')->nullable()->unique();
            $table->text('why')->nullable()->comment('Locked');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('counsel_rooms');
            $table->index(['centre_id', 'room_id', 'day']);
        });

        Schema::create('counsel_safety', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('room_id');
            $table->text('body')->comment('Locked: what helps, who to call, what was agreed');
            $table->boolean('team')->default(false)->comment('The care team of this centre may read it');
            $table->text('because')->comment('Locked: shared without a yes, and why');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('counsel_rooms');
            $table->index(['centre_id', 'patient_id', 'created_at']);
        });

        Schema::create('counsel_looks', function (Blueprint $table) use ($file): void {
            $file($table, false);
            $table->uuid('room_id');
            $table->uuid('staff_member_id');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('counsel_rooms');
            $table->index(['centre_id', 'room_id', 'created_at']);
        });

        Schema::create('births', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->date('born_on');
            $table->text('about')->comment('Locked: time, place, how, weeks, blood, words');
            $table->text('alert')->nullable()->comment('Locked: signs that nobody has answered yet');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'born_on']);
        });

        Schema::create('birth_babies', function (Blueprint $table) use ($file): void {
            $file($table, false);
            $table->uuid('birth_id');
            $table->uuid('patient_id')->nullable()->comment('The own file of the baby');
            $table->unsignedTinyInteger('position');
            $table->text('about')->comment('Locked: name, sex, weight, points, and if the baby lives');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'birth_id'])->references(['centre_id', 'id'])->on('births');
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->index(['centre_id', 'patient_id']);
            $table->unique(['birth_id', 'position']);
        });

        Schema::create('birth_checks', function (Blueprint $table) use ($file): void {
            $file($table, false);
            $table->uuid('birth_id');
            $table->uuid('baby_id')->nullable()->comment('Null: the mother');
            $table->string('moment', 5);
            $table->date('day');
            $table->text('body')->comment('Locked: what was looked at, signs, words. For a line that takes back: why');
            $table->uuid('undoes_id')->nullable()->unique();
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'birth_id'])->references(['centre_id', 'id'])->on('births');
            $table->index(['centre_id', 'birth_id']);
        });

        Schema::create('rounds', function (Blueprint $table) use ($file): void {
            $file($table);
            $table->uuid('staff_member_id')->comment('Who goes');
            $table->date('day');
            $table->string('state', 4)->default('plan')->comment('plan, done, away, no or off');
            $table->string('need', 4)->default('none')->comment('none, soon or now');
            $table->timestampTz('seen_at')->nullable();
            $table->text('about')->comment('Locked: address, why, what to do, what to be careful about');
            $table->text('answer')->nullable()->comment('Locked: what the clinic does about it');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->index(['centre_id', 'staff_member_id', 'day']);
            $table->index(['centre_id', 'day']);
        });

        Schema::create('round_lines', function (Blueprint $table) use ($file): void {
            $file($table, false);
            $table->uuid('round_id');
            $table->text('body')->comment('Locked');
            $table->uuid('made_by');
            $table->uuid('key')->unique();
            $table->timestampTz('at')->comment('When it was tapped. The phone may have had no internet');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'round_id'])->references(['centre_id', 'id'])->on('rounds');
            $table->index(['centre_id', 'round_id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        $this->seal();

        foreach (['counsel_notes', 'counsel_safety', 'counsel_looks', 'birth_checks', 'round_lines'] as $table) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }
    }

    /**
     * The extra lock. Without the name of the counsellor in this transaction the database gives nothing back, also not to a page
     * that somebody writes wrong later. Only App\Counsel\ExtraLock says the name, after a code of the authenticator.
     */
    private function seal(): void
    {
        $me = "nullif(current_setting('app.counsel', true), '')::uuid";
        $mine = "exists (select 1 from counsel_rooms r where r.id = room_id and r.counsellor_id = {$me})";
        $guest = "exists (select 1 from counsel_doors d where d.room_id = %s.room_id and d.staff_member_id = {$me} and d.closed_at is null and d.until_on >= (now() at time zone 'Africa/Johannesburg')::date)";

        foreach (['counsel_notes' => '', 'counsel_safety' => '(team and exists (select 1 from counsel_rooms n where n.safety_id = counsel_safety.id)) or '] as $table => $more) {
            $may = "{$more}{$mine} or ".sprintf($guest, $table);
            DB::statement("create policy extra_lock on {$table} as restrictive using ({$may}) with check ({$mine})");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
