<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Orders of tests, the tube for each of them, and the bags they travel in. Which test it is says something about health, so that is locked like a name. */
return new class extends Migration
{
    private const array TABLES = ['lab_places', 'lab_tests', 'lab_orders', 'lab_bags', 'lab_samples', 'lab_lines'];

    public function up(): void
    {
        $own = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('lab_places', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->string('name', 80);
            $table->boolean('own')->comment('Of this centre itself');
            $table->string('phone', 30)->default('');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('lab_tests', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('lab_id');
            $table->string('name', 80);
            $table->string('tube', 8);
            $table->string('keep', 6);
            $table->unsignedSmallInteger('hours')->nullable()->comment('From taking until the laboratory has it. Null: no limit in the handbook');
            $table->string('prepare', 200)->default('')->comment('For the patient');
            $table->boolean('alone')->default(false)->comment('Needs a tube of its own');
            $table->boolean('active')->default(true);
            $table->uuid('copied_by')->comment('Who compared it with the handbook');
            $table->date('copied_on');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'lab_id'])->references(['centre_id', 'id'])->on('lab_places');
        });

        Schema::create('lab_orders', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->unsignedInteger('number');
            $table->uuid('patient_id');
            $table->text('about')->comment('Locked: why, what to prepare, and who said yes');
            $table->boolean('urgent')->default(false);
            $table->boolean('in_app')->default(false);
            $table->uuid('ordered_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'patient_id']);
        });

        Schema::create('lab_bags', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('lab_id');
            $table->string('keep', 6);
            $table->text('code')->comment('Locked: opens the page for the laboratory');
            $table->text('carrier')->comment('Locked: who took it along');
            $table->timestampTz('sent_at');
            $table->timestampTz('expected_at');
            $table->timestampTz('here_at')->nullable()->comment('All tubes have an answer');
            $table->uuid('packed_by');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'lab_id'])->references(['centre_id', 'id'])->on('lab_places');
            $table->index(['centre_id', 'here_at']);
        });

        Schema::create('lab_samples', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('order_id');
            $table->uuid('patient_id');
            $table->uuid('lab_id');
            $table->text('tests')->comment('Locked: names of the tests');
            $table->string('tube', 8);
            $table->string('keep', 6);
            $table->unsignedSmallInteger('hours')->nullable();
            $table->string('state', 7)->default('wait')->comment('wait, label, taken, sent, here, refused, lost or off');
            $table->string('code', 24)->nullable()->comment('On the tube now. There is none before somebody has checked the patient');
            $table->boolean('sticker')->default(false)->comment('The number of the laboratory, not ours');
            $table->jsonb('old_codes')->default('[]')->comment('Labels that do not count any more');
            $table->uuid('checked_by')->nullable()->comment('Who asked for name and birth date');
            $table->timestampTz('checked_at')->nullable();
            $table->uuid('taken_by')->nullable();
            $table->timestampTz('taken_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->uuid('bag_id')->nullable();
            $table->timestampTz('here_at')->nullable();
            $table->string('refusal', 6)->nullable();
            $table->text('problem')->nullable()->comment('Locked: words');
            $table->timestampTz('ended_at')->nullable()->comment('Refused, lost or cancelled');
            $table->boolean('settled')->default(false)->comment('Taken again, or not needed any more');
            $table->uuid('replaces_id')->nullable()->unique();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('lab_orders');
            $table->foreign(['centre_id', 'lab_id'])->references(['centre_id', 'id'])->on('lab_places');
            $table->foreign(['centre_id', 'bag_id'])->references(['centre_id', 'id'])->on('lab_bags');
            // The same number can never be on two tubes.
            $table->unique(['centre_id', 'code']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'bag_id']);
        });

        Schema::create('lab_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('sample_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'sample_id'])->references(['centre_id', 'id'])->on('lab_samples');
            $table->index(['centre_id', 'sample_id', 'id']);
        });

        // Which centre a code belongs to, before any centre is open. Without the code nobody can read anything here.
        Schema::create('lab_doors', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('bag_id');
            $table->timestampTz('ends_at')->index();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on lab_places, lab_tests, lab_orders, lab_bags, lab_samples from bwm_app');
        DB::statement('revoke update, delete, truncate on lab_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['lab_doors', ...array_reverse(self::TABLES)]);
    }
};
