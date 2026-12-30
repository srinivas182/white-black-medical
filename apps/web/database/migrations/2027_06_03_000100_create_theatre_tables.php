<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The surgeon: consent, marking, three checks and the note of an operation. Tables are only added. */
return new class extends Migration
{
    /** Which columns the program may change. Null: none. */
    private const array TABLES = [
        'theatre_forms' => 'signed_by, signed_at, off_by, off_at',
        'theatre_cases' => 'version, what, side, at, surgeon_id, closed_at, off_by, off_at, off_words',
        'theatre_lines' => null,
    ];

    public function up(): void
    {
        Schema::create('theatre_forms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 7)->comment('consent or check');
            $table->string('lang', 3)->comment('One consent for each language');
            $table->uuid('replaces_id')->nullable();
            $table->jsonb('body')->comment('Words of the hospital. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('theatre_forms')->restrictOnDelete();
        });
        DB::statement('alter table theatre_forms add constraint theatre_form_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)');
        DB::statement('create unique index theatre_forms_one on theatre_forms (centre_id, kind, lang) where signed_at is not null and off_at is null');

        Schema::create('theatre_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('patient_id')->nullable();
            $table->uuid('arrival_id')->nullable()->comment('Somebody from the emergency department, also without a name');
            $table->uuid('operation_id')->nullable()->comment('What was prepared at home');
            $table->unsignedInteger('version')->default(1)->comment('One more when the operation or the side changes. An older yes does not count then');
            $table->text('what')->comment('Locked');
            $table->string('side', 5)->comment('left, right, both or none');
            $table->text('urgent')->nullable()->comment('Locked. Why it cannot wait');
            $table->date('day');
            $table->timestampTz('at')->nullable();
            $table->uuid('surgeon_id')->comment('Who operates');
            $table->uuid('made_by');
            $table->timestampTz('closed_at')->nullable()->comment('The note is signed');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->text('off_words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
            $table->foreign(['centre_id', 'operation_id'])->references(['centre_id', 'id'])->on('operations')->restrictOnDelete();
            $table->index(['centre_id', 'day']);
        });
        DB::statement('alter table theatre_cases add constraint theatre_case_is_somebody check (patient_id is not null or arrival_id is not null)');
        DB::statement('create unique index theatre_cases_one on theatre_cases (centre_id, operation_id) where off_at is null and operation_id is not null');

        Schema::create('theatre_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('case_id');
            $table->uuid('key');
            $table->string('kind', 7)->comment('yes, back, without, mark, unmark, check, on, note, signed, added or changed');
            $table->string('moment', 5)->nullable()->comment('sleep, cut or leave');
            $table->unsignedInteger('version');
            $table->text('body')->comment('Locked');
            $table->uuid('staff_id');
            $table->timestampTz('happened_at');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }

        // What was signed never changes. Not by the program, and not by mistake.
        DB::statement(<<<'SQL'
            create function theatre_stays() returns trigger language plpgsql as $$
            begin
                if tg_table_name = 'theatre_forms' then
                    if old.signed_at is not null and (new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at) then
                        raise exception 'A signed form cannot be changed. Write a new version.';
                    end if;
                elsif old.closed_at is not null then
                    raise exception 'The note is signed. Only add to it.';
                end if;
                return new;
            end $$
            SQL);

        foreach (['theatre_forms', 'theatre_cases'] as $name) {
            DB::statement("create trigger {$name}_stay before update on {$name} for each row execute function theatre_stays()");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(array_keys(self::TABLES)));
        DB::statement('drop function if exists theatre_stays()');
    }
};
