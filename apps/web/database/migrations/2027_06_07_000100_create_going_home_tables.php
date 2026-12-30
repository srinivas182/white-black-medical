<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The page for going home: sheets of the hospital, the page of one patient, other languages, and what was said back. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'home_sheets' => 'signed_by, signed_at, off_by, off_at',
        'home_papers' => 'signed_by, signed_at, off_by, off_at',
        'home_words' => 'checked_by, checked_at, off_at',
        'home_lines' => null,
    ];

    public function up(): void
    {
        Schema::create('home_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('replaces_id')->nullable()->comment('The version before this one');
            $table->string('name', 120);
            $table->jsonb('lines')->comment('What the hospital always says for this. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('home_sheets')->restrictOnDelete();
        });
        DB::statement('alter table home_sheets add constraint home_sheet_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)');

        Schema::create('home_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('sheet_id')->nullable()->comment('The sheet it was begun with');
            $table->uuid('key');
            $table->text('lines')->comment('Locked');
            $table->date('asks_until')->nullable()->comment('Until when somebody answers questions in the app. Null: only by phone');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('home_sheets')->restrictOnDelete();
        });
        DB::statement('alter table home_papers add constraint home_paper_signature check ((signed_by is null) = (signed_at is null))');
        // One that counts, and one that somebody writes.
        DB::statement('create unique index home_papers_one on home_papers (centre_id, stay_id, (signed_at is null)) where off_at is null');

        Schema::create('home_words', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('sheet_id')->nullable();
            $table->uuid('paper_id')->nullable();
            $table->string('lang', 3);
            $table->text('body')->comment('Locked. The same lines in another language, with the English that was in front of the writer');
            $table->uuid('made_by');
            $table->uuid('checked_by')->nullable()->comment('Somebody else who speaks it. Before that no patient sees it');
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'sheet_id'])->references(['centre_id', 'id'])->on('home_sheets')->restrictOnDelete();
            $table->foreign(['centre_id', 'paper_id'])->references(['centre_id', 'id'])->on('home_papers')->restrictOnDelete();
        });
        DB::statement('alter table home_words add constraint home_words_have_a_second_person check ((checked_by is null) = (checked_at is null) and checked_by is distinct from made_by), add constraint home_words_are_of_one check ((sheet_id is null) <> (paper_id is null))');
        DB::statement('create unique index home_words_one on home_words (centre_id, coalesce(sheet_id, paper_id), lang) where checked_at is not null and off_at is null');

        // Signed or compared words never change. Not by the program, and not by mistake.
        DB::statement(<<<'SQL'
            create function home_text_stays() returns trigger language plpgsql as $$
            begin
                if tg_table_name = 'home_words' then
                    if old.checked_at is not null and (new.checked_by is distinct from old.checked_by or new.checked_at is distinct from old.checked_at) then
                        raise exception 'Compared words cannot be changed. Write them again.';
                    end if;
                elsif old.signed_at is not null and (new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at) then
                    raise exception 'A signed page cannot be changed. Write a new version.';
                end if;
                return new;
            end $$
            SQL);

        foreach (['home_sheets', 'home_papers', 'home_words'] as $name) {
            DB::statement("create trigger {$name}_stay before update on {$name} for each row execute function home_text_stays()");
        }

        Schema::create('home_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('paper_id')->comment('The version that was read');
            $table->uuid('key');
            $table->string('kind', 6)->comment('said, heard, read, given, ask or reply');
            $table->text('body')->comment('Locked');
            $table->text('by')->comment('Locked. Who said it');
            $table->uuid('staff_id')->nullable()->comment('Null: in the own account');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'paper_id'])->references(['centre_id', 'id'])->on('home_papers')->restrictOnDelete();
            $table->index(['centre_id', 'paper_id', 'id']);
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
        DB::statement('drop function if exists home_text_stays()');
    }
};
