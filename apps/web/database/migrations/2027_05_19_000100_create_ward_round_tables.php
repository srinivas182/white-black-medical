<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The day of a ward doctor: sets of orders, tasks for the ward, and calls that need an answer. */
return new class extends Migration
{
    private const array KEPT = ['ward_orders', 'ward_call_lines', 'ward_call_rules'];

    private const array TABLES = ['ward_sets', 'ward_orders', 'ward_tasks', 'ward_calls', 'ward_call_lines', 'ward_call_rules'];

    public function up(): void
    {
        Schema::create('ward_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('replaces_id')->nullable()->comment('The version before this one');
            $table->string('name', 120);
            $table->jsonb('lines')->comment('kind: test, task or think. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('ward_sets')->restrictOnDelete();
        });
        DB::statement('alter table ward_sets add constraint set_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)');
        // What was signed stays as it was signed.
        DB::statement(<<<'SQL'
            create function ward_set_stays() returns trigger language plpgsql as $$
            begin
                if old.signed_at is not null and (new.lines is distinct from old.lines or new.name is distinct from old.name or new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at or new.made_by is distinct from old.made_by) then
                    raise exception 'A signed set cannot be changed. Write a new version.';
                end if;
                return new;
            end $$
            SQL);
        DB::statement('create trigger ward_set_stays before update on ward_sets for each row execute function ward_set_stays()');

        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        };

        Schema::create('ward_orders', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('set_id')->nullable();
            $table->uuid('lab_order_id')->nullable();
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->foreign(['centre_id', 'set_id'])->references(['centre_id', 'id'])->on('ward_sets')->restrictOnDelete();
        });

        Schema::create('ward_tasks', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('order_id');
            $table->text('words')->comment('Locked');
            $table->string('due', 8)->comment('now, today or stay');
            $table->unsignedSmallInteger('place');
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->text('end_words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'stay_id']);
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('ward_orders')->restrictOnDelete();
        });
        DB::statement('alter table ward_tasks add constraint task_ends_once check ((done_at is null) = (done_by is null) and (off_at is null) = (off_by is null) and (done_at is null or off_at is null))');

        Schema::create('ward_calls', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('urgency', 8)->comment('now, soon or today');
            $table->text('what')->comment('Locked. What happened');
            $table->text('now')->nullable()->comment('Locked. How the patient is');
            $table->text('ask')->comment('Locked. What the ward needs');
            $table->uuid('made_by');
            $table->uuid('doctor_id')->comment('With whom it stands now');
            $table->string('state', 8)->default('open')->comment('open, coming, said, here or off');
            $table->timestampTz('limit_at')->nullable()->comment('From the rule of the hospital. Null: there was none');
            $table->timestampTz('answered_at')->nullable();
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('told_next_at')->nullable();
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('ward_call_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('call_id');
            $table->string('kind', 8)->comment('asked, coming, said, pass, here, off or late');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('to_id')->nullable();
            $table->uuid('made_by')->nullable()->comment('Null: the program');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'call_id', 'id']);
            $table->foreign(['centre_id', 'call_id'])->references(['centre_id', 'id'])->on('ward_calls')->restrictOnDelete();
        });

        Schema::create('ward_call_rules', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->jsonb('minutes')->comment('For now, soon and today');
            $table->string('next_name', 80)->comment('Who is called when nobody answers');
            $table->string('next_phone', 30);
            $table->string('words', 300)->comment('Who decided it');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        foreach (self::KEPT as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        DB::statement('drop function if exists ward_set_stays()');
    }
};
