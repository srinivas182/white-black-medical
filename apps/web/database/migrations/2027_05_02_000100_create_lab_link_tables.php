<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Machines of the laboratory that send by themselves: how each one talks, every message as it came, and what a person made of it. */
return new class extends Migration
{
    private const array TABLES = ['lab_links', 'lab_messages', 'lab_says'];

    public function up(): void
    {
        Schema::create('lab_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('machine_id');
            $table->string('way', 4)->comment('astm, hl7 or file');
            $table->string('sample_at', 8)->comment('Only HL7: where the number of the tube stands');
            $table->jsonb('columns')->comment('Only a file: the heading of each column');
            $table->jsonb('plain')->comment('Signs of the machine that need no second look');
            $table->jsonb('codes')->comment('Code of the machine to one value of one test. Without a test: not used here');
            $table->jsonb('controls')->comment('Which control tube and code is which level');
            $table->unsignedSmallInteger('quiet_hours')->nullable();
            $table->string('state', 7)->comment('off, on or stopped');
            $table->string('key_print', 64)->nullable()->comment('Fingerprint. The key itself is shown once and never kept');
            $table->timestampTz('key_at')->nullable();
            $table->timestampTz('last_at')->nullable()->comment('The last message');
            $table->timestampTz('beat_at')->nullable()->comment('The last sign of life of the small program');
            $table->unsignedInteger('queue')->default(0)->comment('What still waits on the computer in the laboratory');
            $table->string('trouble', 200)->nullable();
            $table->uuid('set_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'machine_id']);
            $table->foreign(['centre_id', 'machine_id'])->references(['centre_id', 'id'])->on('lab_machines');
        });

        Schema::create('lab_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('machine_id');
            $table->string('way', 4);
            $table->string('print', 64)->comment('The same message sent again is kept once');
            $table->text('said')->comment('As it came, locked with the key of the centre');
            $table->unsignedInteger('size');
            $table->boolean('cut')->comment('It broke off');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'machine_id', 'print']);
            $table->index(['centre_id', 'machine_id', 'created_at']);
            $table->foreign(['centre_id', 'machine_id'])->references(['centre_id', 'id'])->on('lab_machines');
        });

        Schema::create('lab_says', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('machine_id');
            $table->uuid('message_id');
            $table->string('kind', 7)->comment('result or control');
            $table->uuid('work_id')->nullable();
            $table->text('said')->comment('Number of the tube and values, locked with the key of the centre');
            $table->jsonb('reasons');
            $table->boolean('outside')->default(false)->comment('A control outside its limits');
            $table->string('state', 5)->comment('wait, taken, away or old');
            $table->uuid('result_id')->nullable();
            $table->boolean('changed')->default(false)->comment('A person changed a value before it counted');
            $table->text('words')->nullable();
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz(6);
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'machine_id'])->references(['centre_id', 'id'])->on('lab_machines');
            $table->foreign(['centre_id', 'message_id'])->references(['centre_id', 'id'])->on('lab_messages');
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->index(['centre_id', 'state', 'machine_id']);
            $table->index(['centre_id', 'work_id']);
            $table->index(['centre_id', 'created_at']);
        });
        DB::statement("alter table lab_says add constraint lab_says_state check (state in ('wait', 'taken', 'away', 'old'))");

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on lab_links, lab_messages, lab_says from bwm_app');
        DB::statement('revoke update on lab_messages from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
