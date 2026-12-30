<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The final bill of a stay: what the program found, what a person changed and why, and which bill came out of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stay_items', fn (Blueprint $table) => $table->string('vat_kind', 10)->nullable()->comment('standard, zero or exempt. Null: the hospital has not said it'));

        Schema::create('stay_finals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('list_id')->nullable()->comment('The price list that a person chose');
            $table->text('lines')->comment('Locked. Item, name, unit, count, price as it was, what was found, and why it is different');
            $table->text('left_out')->comment('Locked. What has no price, and what a person said about it');
            $table->text('none_why')->nullable()->comment('Locked. Billed in another way, or not at all. Then there is no list and no line');
            $table->text('words')->nullable()->comment('Locked. For the patient');
            $table->unsignedBigInteger('total_cents');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('bill_id')->nullable();
            $table->timestampTz('off_at')->nullable()->comment('Written again, or the bill was taken back');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'list_id'])->references(['centre_id', 'id'])->on('stay_lists')->restrictOnDelete();
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete();
        });
        DB::statement('alter table stay_finals add constraint stay_final_closed check ((closed_at is null) = (bill_id is null) and (closed_at is null) = (closed_by is null) and (list_id is null) = (none_why is not null) and (none_why is null or bill_id is null))');
        // One bill for one stay.
        DB::statement('create unique index stay_finals_one on stay_finals (centre_id, stay_id) where off_at is null');
        DB::statement(<<<'SQL'
            create function stay_final_stays() returns trigger language plpgsql as $$
            begin
                if old.closed_at is not null and (new.bill_id is distinct from old.bill_id or new.closed_at is distinct from old.closed_at or new.closed_by is distinct from old.closed_by) then
                    raise exception 'A closed bill of a stay cannot be changed.';
                end if;
                return new;
            end $$
            SQL);
        DB::statement('create trigger stay_finals_stay before update on stay_finals for each row execute function stay_final_stays()');
        (new CentreSeparation(DB::connection()))->protect('stay_finals');
        DB::statement('revoke update, delete, truncate on stay_finals from bwm_app');
        DB::statement('grant update (closed_by, closed_at, bill_id, off_at) on stay_finals to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_finals');
        DB::statement('drop function if exists stay_final_stays()');
        Schema::table('stay_items', fn (Blueprint $table) => $table->dropColumn('vat_kind'));
    }
};
