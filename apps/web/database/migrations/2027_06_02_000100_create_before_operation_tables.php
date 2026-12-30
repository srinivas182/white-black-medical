<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What somebody reads and answers at home before an operation, in words that the hospital has written and a doctor has signed. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'operation_sheets' => 'signed_by, signed_at, off_by, off_at',
        'operation_words' => 'checked_by, checked_at, off_at',
        'operations' => 'sheet_id, at, tell, reminded_for, off_at, off_by',
        'operation_lines' => null,
    ];

    public function up(): void
    {
        Schema::create('operation_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('replaces_id')->nullable()->comment('The version before this one');
            $table->string('name', 120);
            $table->jsonb('body')->comment('Parts, questions and hours without food. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('operation_sheets')->restrictOnDelete();
        });
        DB::statement('alter table operation_sheets add constraint operation_sheet_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)');

        Schema::create('operation_words', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('sheet_id');
            $table->string('lang', 3);
            $table->jsonb('body')->comment('The same parts in another language');
            $table->uuid('made_by');
            $table->uuid('checked_by')->nullable()->comment('Somebody else who speaks it. Before that no patient sees it');
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('operation_sheets')->restrictOnDelete();
        });
        DB::statement('alter table operation_words add constraint operation_words_have_a_second_person check ((checked_by is null) = (checked_at is null) and checked_by is distinct from made_by)');
        DB::statement('create unique index operation_words_one on operation_words (centre_id, sheet_id, lang) where checked_at is not null and off_at is null');

        // Signed or checked words never change. Not by the program, and not by mistake.
        DB::statement(<<<'SQL'
            create function operation_text_stays() returns trigger language plpgsql as $$
            begin
                if tg_table_name = 'operation_sheets' then
                    if old.signed_at is not null and (new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at) then
                        raise exception 'A signed sheet cannot be changed. Write a new version.';
                    end if;
                elsif old.checked_at is not null and (new.checked_by is distinct from old.checked_by or new.checked_at is distinct from old.checked_at) then
                    raise exception 'Checked words cannot be changed. Write them again.';
                end if;
                return new;
            end $$
            SQL);

        foreach (['operation_sheets', 'operation_words'] as $name) {
            DB::statement("create trigger {$name}_stay before update on {$name} for each row execute function operation_text_stays()");
        }

        Schema::create('operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->uuid('sheet_id');
            $table->timestampTz('at')->nullable()->comment('When it begins. Null: nobody has said it, and then no hour is shown');
            $table->string('tell', 7)->nullable()->comment('ahead or changed: a message has to go out');
            $table->timestampTz('reminded_for')->nullable()->comment('The beginning for which somebody was reminded');
            $table->uuid('made_by');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'plan_id'])->references(['centre_id', 'id'])->on('stay_plans')->restrictOnDelete();
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('operation_sheets')->restrictOnDelete();
        });
        DB::statement('create unique index operations_one on operations (centre_id, plan_id) where off_at is null');

        Schema::create('operation_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('operation_id');
            $table->uuid('sheet_id')->comment('The version that was on the page');
            $table->uuid('key');
            $table->string('kind', 7)->comment('answers, times, read, ask, no, again, seen or reply');
            $table->text('body')->comment('Locked');
            $table->text('by')->comment('Locked. Who said it');
            $table->uuid('staff_id')->nullable()->comment('Null: in the own account');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'operation_id'])->references(['centre_id', 'id'])->on('operations')->restrictOnDelete();
            $table->index(['centre_id', 'operation_id', 'id']);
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
        array_map(Schema::dropIfExists(...), array_reverse(array_keys(self::TABLES)));
        DB::statement('drop function if exists operation_text_stays()');
    }
};
