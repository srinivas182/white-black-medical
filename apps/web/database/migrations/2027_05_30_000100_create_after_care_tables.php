<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Money after an emergency: what was done, who pays, and which day somebody has to look again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('after_cares', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('arrival_id');
            $table->timestampTz('calm_at')->nullable()->comment('The care team says that the emergency is over');
            $table->uuid('calm_by')->nullable();
            $table->boolean('emergency')->nullable()->comment('As the care team wrote it');
            $table->jsonb('done')->nullable()->comment('Service and how often. No illness');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->string('payer', 8)->nullable();
            $table->date('given_on')->nullable()->comment('Asked outside of the program');
            $table->text('reference')->nullable()->comment('Locked');
            $table->timestampTz('settled_at')->nullable()->comment('Somebody outside has paid');
            $table->uuid('settled_by')->nullable();
            $table->date('watch_on')->nullable()->comment('Typed by the hospital');
            $table->text('watch_words')->nullable()->comment('Locked');
            $table->uuid('bill_id')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->text('off_why')->nullable()->comment('Locked');
            $table->uuid('off_asked_by')->nullable();
            $table->timestampTz('off_asked_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->boolean('off_alone')->default(false)->comment('Nobody else here could say yes');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'arrival_id']);
            $table->unique(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
        });
        DB::statement('alter table after_cares add constraint somebody_else_lets_go check ((off_at is null) = (off_by is null) and (off_at is null or (off_asked_by is not null and (off_alone or off_by <> off_asked_by))))');
        DB::statement('alter table after_cares add constraint never_a_bill_and_let_go check (off_at is null or bill_id is null)');

        Schema::create('after_care_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('after_care_id');
            $table->string('kind', 8)->comment('calm, done, file, payer, given, settled, no, watch, billed, told, asks, back or off');
            $table->text('body')->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->foreign(['centre_id', 'after_care_id'])->references(['centre_id', 'id'])->on('after_cares')->restrictOnDelete();
            $table->index(['centre_id', 'after_care_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['after_cares', 'after_care_lines']);
        DB::statement('revoke delete, truncate on after_cares from bwm_app');
        DB::statement('revoke update on after_cares from bwm_app');
        DB::statement('grant update (calm_at, calm_by, emergency, done, done_by, done_at, payer, given_on, reference, settled_at, settled_by, watch_on, watch_words, bill_id, told_at, off_why, off_asked_by, off_asked_at, off_by, off_at, off_alone) on after_cares to bwm_app');
        DB::statement('revoke update, delete, truncate on after_care_lines from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('after_care_lines');
        Schema::dropIfExists('after_cares');
    }
};
