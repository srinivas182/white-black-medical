<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was given, refused or not given, with the time and the names. A mistake is taken back and stays readable. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'medicine_gives' => 'done_at, done_by, second_by, second_at, reasons, use_id, undone_at, undone_by, undone_words',
        'medicine_round_rules' => 'signed_by, signed_at, off_by, off_at',
    ];

    public function up(): void
    {
        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
        };
        $at = function (Blueprint $table, string $column, string $on, bool $null = false): void {
            $table->uuid($column)->nullable($null);
            $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
        };

        Schema::create('medicine_gives', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'stay_id', 'stays');
            $at($table, 'patient_id', 'patients');
            $at($table, 'medicine_id', 'stay_medicines');
            $table->timestampTz('due_at')->nullable()->comment('Null: only when needed');
            $table->string('kind', 8)->comment('given, refused, not or later');
            $table->string('why', 10)->nullable()->comment('Why it was not given');
            $table->text('words')->nullable()->comment('Locked');
            $table->text('amount')->nullable()->comment('Locked. Only when it is not the signed amount');
            $table->text('reasons')->nullable()->comment('Locked. Each thing that was in the way, and what the person wrote about it');
            $table->timestampTz('done_at')->nullable()->comment('Null: prepared, and a second person has to look');
            $table->uuid('done_by')->nullable();
            $table->boolean('band')->comment('The band was scanned before');
            $table->boolean('box')->comment('The box was scanned and fits');
            $at($table, 'item_id', 'shelf_items', true);
            $table->string('batch', 40)->default('');
            $at($table, 'use_id', 'ward_stock_uses', true);
            $table->boolean('two')->comment('The rule of the hospital wants two names');
            $table->uuid('second_by')->nullable();
            $table->timestampTz('second_at')->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('undone_by')->nullable();
            $table->text('undone_words')->nullable()->comment('Locked');
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('medicine_round_rules', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('source', 300);
            $table->unsignedSmallInteger('early')->nullable()->comment('Minutes before the time. Null: every earlier one needs words');
            $table->unsignedSmallInteger('late')->nullable()->comment('Minutes. Null: the page only says the time');
            $table->unsignedSmallInteger('missed')->nullable();
            $table->jsonb('schedules')->comment('These need two people');
            $table->jsonb('words')->comment('A medicine with one of these words needs two people');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
        });

        // One answer for one time, also when two people tap at the same moment.
        DB::statement("create unique index medicine_gives_once on medicine_gives (centre_id, medicine_id, due_at) where due_at is not null and undone_at is null and kind <> 'later'");
        DB::statement('alter table medicine_gives add constraint medicine_gives_two_people check (second_by is null or second_by <> made_by)');
        DB::statement('alter table medicine_round_rules add constraint medicine_round_rules_two_people check (signed_by is null or signed_by <> made_by)');
        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table => $changes) {
            $separation->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            DB::statement("grant update ({$changes}) on {$table} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_keys(self::TABLES));
    }
};
