<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('file_number');
            // Locked with the key of the centre.
            $table->text('first_name');
            $table->text('last_name');
            $table->text('birth_date');
            $table->text('id_number')->nullable();
            $table->text('phone')->nullable();
            $table->text('medical_aid')->nullable();
            // Not enough to recognise somebody, needed for numbers on My day.
            $table->string('id_kind', 10);
            $table->string('sex', 10);
            $table->string('payer', 20);
            // Marks to search with. Made with a key of this centre, so they mean nothing anywhere else.
            $table->char('id_mark', 32)->nullable();
            $table->char('phone_mark', 32)->nullable();
            $table->char('birth_mark', 32);
            $table->unsignedSmallInteger('seconds')->nullable()->comment('How long the registration took');
            $table->uuid('registered_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'file_number']);
            $table->unique(['centre_id', 'id_mark']);
            $table->index(['centre_id', 'phone_mark']);
            $table->index(['centre_id', 'birth_mark']);
            $table->index(['centre_id', 'created_at']);
        });
        DB::statement('alter table patients add column name_marks text[] not null');
        DB::statement('create index patients_name_marks on patients using gin (name_marks)');

        Schema::table('activities', function (Blueprint $table): void {
            $table->uuid('patient_id')->nullable()->comment('Who looked at or changed which patient');
            $table->index(['centre_id', 'patient_id', 'id']);
        });

        (new CentreSeparation(DB::connection()))->protect('patients');
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('patient_id'));
        Schema::dropIfExists('patients');
    }
};
